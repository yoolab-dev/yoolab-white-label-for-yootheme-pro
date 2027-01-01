#!/usr/bin/env bash
# Browser checks on White Label's own lab (tests/e2e/lab): WordPress and Joomla 6 and 5.4 with YOOtheme Pro, and two of them
# once more on the newest PHP. Start it once with tests/e2e/lab/setup.sh.
# Builds the plugin, installs and enables it, runs the checks, then leaves the site as found: theme
# config (and on Joomla the update-site key) restored from a backup, test client and test images
# deleted, plugin disabled and removed. Uses its own headless playwright-cli session per site and
# closes only that one, so the sites can be tested at the same time. PHP must report nothing about the plugin
# meanwhile; on the two sites with the newest PHP that includes deprecations and notices.
# In Chrome also what does not depend on the browser: requests past it, and the plugin's own faults (faults.py).
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [all|"<site> <site>..."]   (several sites: at the same time; the output comes site by site)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
#   PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
#   LANE=<n>: on a copy of the lab (lab/compose.sh), so that several browsers can run at the same time.
#   BUILT=1: dist/ holds the build already; needed then, because they share it.
#   FAULTS=0 leaves faults.py out. upgrade.sh runs on its own.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
for site in $sites; do [[ -n "${base[$site]:-}" ]] || { echo "e2e: unknown site '$site' ($all_sites)" >&2; exit 2; }; done
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "e2e: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
# Once, before the sites start: they share dist/.
[[ -n "${BUILT:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export BUILT=1
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/run.sh" $sites
    exit
fi
target="$sites"
if [[ -z "${E2E_TRY:-}" ]]; then
    runs "$target"
    for try in 1 2 3; do # again from the start when Chrome lost files of the lab to a change in this machine's network (75, see wrap.js)
        status=0
        E2E_TRY=$try "$here/run.sh" "$target" || status=$?
        [[ $status == 75 && $try != 3 ]] || break
        echo "$target: run again"
    done
    [[ $status != 75 ]] || echo "FAIL $target: void three times, too many containers start and stop on this machine"
    [[ $status == 0 ]] || failed=1
    if [[ "$browser" == chrome && "${FAULTS:-1}" != 0 ]]; then python3 "$here/faults.py" "$target" || failed=1; fi
    exit "$failed"
fi
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
session="whitelabel-e2e${LANE:+-$LANE}-$target"
wp_base="${base[$target]}"
j_base="${base[$target]}"
tw_base="http://$host:8915" # the WordPress where the child theme is activated (lab/docker-compose.yml, wordpress-child)
platform="$(cms "$target")"
brand="Acme E2E"
work="$(mktemp -d)"
started="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

site="$target" # for wp()
container() {
    local cid
    cid="$(compose ps -q "$1")"
    if [[ -z "$cid" ]]; then
        echo "e2e: lab service $1 is not running (start it with tests/e2e/lab/setup.sh)" >&2
        exit 2
    fi
    echo "$cid"
}

# --- WordPress helpers (the site's wp-cli shares /var/www/html with it)
wp_plugin_dir=/var/www/html/wp-content/plugins/$slug
wp_fixture() {
    docker cp "$root/tests/e2e/fixtures.php" "$wp_cid":/var/www/html/whitelabel-fixtures.php
    wp eval-file /var/www/html/whitelabel-fixtures.php "$1" | tail -1
    docker exec "$wp_cid" rm -f /var/www/html/whitelabel-fixtures.php
}

# --- The WordPress where the child theme is activated
twp() { wp_on wordpress-child "$@"; }
child=acme-e2e # the folder of the child theme

# --- Joomla helpers (CLI and plain PHP inside the joomla container)
joomla_cli() { docker exec -u www-data "$j_cid" php /var/www/html/cli/joomla.php "$@" -n 2>/dev/null; }
joomla_fixture() {
    docker cp "$root/tests/e2e/joomla-fixtures.php" "$j_cid":/tmp/whitelabel-fixtures.php
    docker exec "$j_cid" php /tmp/whitelabel-fixtures.php "$1" | tail -1
    docker exec "$j_cid" rm -f /tmp/whitelabel-fixtures.php
}
# shellcheck disable=SC2329 # used by cleanup (EXIT trap)
joomla_extension_id() { joomla_cli extension:list --type=plugin | awk '/Yoolab White Label for YOOtheme Pro/ {print $(NF-3)}'; }
j_user=whitelabel_e2e_client

# shellcheck disable=SC2329 # invoked by the EXIT trap below
cleanup() {
    rm -rf "$work"
    rm -f "$root/.playwright/$session.zip"
    (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)
    if [[ -n "${wp_cid:-}" ]]; then
        wp_fixture cleanup >/dev/null || true
        wp plugin deactivate "$slug" >/dev/null || true
        docker exec "$wp_cid" rm -rf "$wp_plugin_dir" || true
    fi
    if [[ -n "${j_cid:-}" ]]; then
        joomla_fixture cleanup >/dev/null || true
        joomla_cli user:delete --username="$j_user" >/dev/null || true
        docker exec "$j_cid" rm -rf /var/www/html/images/whitelabel-e2e || true
        local id
        id="$(joomla_extension_id || true)"
        if [[ -n "$id" ]]; then joomla_cli extension:remove "$id" >/dev/null || true; fi
    fi
}
trap cleanup EXIT

json_field() { node -e 'process.stdout.write(String(JSON.parse(process.argv[1])[process.argv[2]] ?? ""))' "$1" "$2"; }

result() {
    if [[ "$2" == pass ]]; then echo "PASS  $1"; else echo "FAIL  $1  ($3)"; failed=1; fi
}

# run <checks.js> <label> <sed-expr...>: fills placeholders, prints PASS/FAIL lines, counts failures.
run() {
    local file="$1" label="$2"
    shift 2
    local code="$work/$label.js"
    sed -e "/^TEST\$/{r $here/$file" -e 'd}' "$here/wrap.js" | sed "$@" -e "s#JOOMLA_BASE#${j_base}#g" -e "s#WP_BASE#${wp_base}#g" -e "s#TW_BASE#${tw_base}#g" -e "s#PLATFORM#${platform}#g" >"$code"
    local attempt status
    for attempt in 1 2; do
        # A dialog left open by the previous script (beforeunload) blocks every command; dismiss it.
        "$cli" -s="$session" dialog-accept >/dev/null 2>&1 || true
        "$cli" -s="$session" --raw run-code --filename="$code" >"$work/out" 2>"$work/err" || true
        if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' "$work/out" "$work/err"; then # with the number: the output may repeat the code too
            echo "$target $label: void. $(grep -hoE 'Chrome dropped [0-9]+ [^"]*' "$work/out" "$work/err" | sort -u | cut -c1-200)"
            exit 75
        fi
        status=0
        # shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
        node -e '
      const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
      let results;
      try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
      catch { console.error("e2e: unexpected output:\n" + raw.slice(0, 1500)); process.exit(2); }
      let failed = 0;
      // a11y.e2e.js also returns what is wrong without the plugin (told, not counted) and what its second run needs.
      for (const { note } of results) if (note) console.log(`note  ${note}`);
      for (const { seen } of results) if (seen) require("fs").writeFileSync(process.argv[3], JSON.stringify(seen));
      results = results.filter(r => r.name);
      for (const r of results) {
        if (!r.pass) failed++;
        console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
      }
      console.log(`${results.length - failed}/${results.length} passed (${process.argv[2]})\n`);
      process.exit(failed ? 1 : 0);
    ' "$work/out" "$label" "$work/seen" || status=$?
        # Exit 2 = no results at all (the browser stalled, e.g. a customizer that never
        # loaded): run the script once more, visibly. Assertion failures (exit 1) are final.
        if [[ "$status" -eq 2 && "$attempt" -eq 1 ]]; then
            echo "RETRY $label (no results: browser stalled)"
            continue
        fi
        if [[ "$status" -ne 0 ]]; then failed=1; fi
        break
    done
}

# a11y <on|off> <user> <password> <sed-expr...>: the keyboard and axe-core (a11y.e2e.js), with the plugin on first, then with it off.
a11y() {
    local mode="$1" user="$2" password="$3"
    shift 3
    run a11y.e2e.js "$platform-a11y-$mode" -e "/^SEEN\$/{r $work/seen" -e 'd}' -e "s#RUN_MODE#$mode#g" -e "s#WANTED_BROWSER#$browser#g" \
        -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#$user#" -e "s#CLIENT_PASSWORD#$password#" "$@"
}

# expect_state <label> <want> <got>
expect_state() {
    if [[ "$3" == "$2" ]]; then result "$1" pass; else result "$1" fail "got $3, want $2"; fi
}

# log_checks <container> <label>: the guard logged key names, and no sentinel value reached the log.
log_checks() {
    docker logs --since "$started" "$1" >"$work/log" 2>&1
    if grep -q '"event":"protected_keys_reset"' "$work/log"; then
        result "$2 log: protected_keys_reset WARN" pass
    else
        result "$2 log: protected_keys_reset WARN" fail "no matching line in container log"
    fi
    if grep -q 'E2E-ATTACK\|E2E-SENTINEL\|E2E-MARKER' "$work/log"; then
        result "$2 log: no protected values in the log" fail "a sentinel value was logged"
    else
        result "$2 log: no protected values in the log" pass
    fi
}

[[ -f "$root/node_modules/axe-core/axe.min.js" ]] || { echo "e2e: axe-core is missing, run: npm ci" >&2; exit 2; }
echo null >"$work/seen"
mkdir -p "$root/.playwright"
cd "$root"
since="$(log_mark "$target")"
"$cli" -s="$session" open about:blank >/dev/null

if [[ "$platform" == wordpress ]]; then
    wp_cid="$(container "$target")"
    echo "== WordPress: build and install"
    docker exec "$wp_cid" rm -rf "$wp_plugin_dir"
    docker cp "$root/dist/wordpress/$slug" "$wp_cid":"$wp_plugin_dir"
    docker cp "$root/tests/e2e/thirdparty" "$wp_cid":"$wp_plugin_dir/modules/e2e-thirdparty"
    docker exec "$wp_cid" chown -R 33:33 "$wp_plugin_dir"
    wp plugin activate "$slug" | tail -1
    if [[ "$(wp plugin get "$slug" --field=status | tail -1)" != active ]]; then
        echo "e2e: plugin did not activate" >&2
        exit 2
    fi
    echo

    wp_fixture reset >/dev/null
    run admin.e2e.js wordpress-agency -e "s#BRAND_VALUE#${brand}#g"

    creds="$(wp_fixture client)"
    user="$(json_field "$creds" user)"
    pass="$(json_field "$creds" password)"
    wp_fixture news >/dev/null
    run client.e2e.js wordpress-client -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#${user}#" -e "s#CLIENT_PASSWORD#${pass}#"

    expect_state "client: YOOtheme's news modal was due on that visit" "true" "$(json_field "$(wp_fixture state)" news_seen)"

    echo "== WordPress: save guard"
    wp_fixture sentinel >/dev/null
    tamper_wp=(-e "s#BASE_URL#WP_BASE#" -e "s#THEME_ID#0#")
    run tamper.e2e.js wordpress-tamper-client "${tamper_wp[@]}" -e "s#LOGIN_USER#${user}#" -e "s#LOGIN_PASSWORD#${pass}#" -e "s#LEGIT_VALUE#client-change#" -e "s#LABEL#client#g" -e "s#EXPECT_KEY#absent#g"
    state="$(wp_fixture state)"
    expect_state "guard: client cannot change protected keys, legitimate change saved" \
        "E2E-SENTINEL|false|client-change" "$(json_field "$state" apikey)|$(json_field "$state" webp)|$(json_field "$state" cmonitor)"
    expect_state "guard: client cannot change a third-party field in a hidden panel" "E2E-SENTINEL" "$(json_field "$state" thirdparty)"
    log_checks "$wp_cid" wordpress
    run tamper.e2e.js wordpress-tamper-agency "${tamper_wp[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-change#" -e "s#LABEL#agency control#g" -e "s#EXPECT_KEY#present#g"
    state="$(wp_fixture state)"
    expect_state "guard: agency (control) changes protected keys" \
        "E2E-ATTACK|true|agency-change" "$(json_field "$state" apikey)|$(json_field "$state" webp)|$(json_field "$state" cmonitor)"
    expect_state "guard: agency (control) changes the third-party field" "E2E-ATTACK" "$(json_field "$state" thirdparty)"
    echo

    echo "== WordPress: locale"
    wp_fixture locale >/dev/null
    run locale.e2e.js wordpress-locale -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#${user}#" -e "s#CLIENT_PASSWORD#${pass}#"

    echo "== WordPress: logo and icon"
    for f in logo icon screenshot; do docker cp "$root/tests/e2e/assets/whitelabel-e2e-$f.png" "$wp_cid":/var/www/html/; done
    media="$(wp_fixture media)"
    docker exec "$wp_cid" rm -f /var/www/html/whitelabel-e2e-logo.png /var/www/html/whitelabel-e2e-icon.png /var/www/html/whitelabel-e2e-screenshot.png
    logo_id="$(json_field "$media" logo)"
    icon_id="$(json_field "$media" icon)"
    if [[ ! "$logo_id" =~ ^[0-9]+$ || ! "$icon_id" =~ ^[0-9]+$ ]]; then
        echo "e2e: media import failed: $media" >&2
        exit 2
    fi
    run images.e2e.js wordpress-images -e "s#BRAND_VALUE#${brand}#g" -e "s#LOGO_ID#${logo_id}#g" -e "s#ICON_ID#${icon_id}#g"

    echo "== WordPress: keyboard and assistive technology"
    a11y on "$user" "$pass"

    echo "== WordPress: child theme (download)"
    shot_id="$(json_field "$media" screenshot)"
    # Below the current directory: Firefox and WebKit run in a container that sees nothing else.
    child_zip="$root/.playwright/$session.zip"
    rm -f "$child_zip"
    run child-theme.e2e.js wordpress-child-theme -e "s#SCREENSHOT_ID#${shot_id}#g" -e "s#DOWNLOAD_PATH#${child_zip}#g" -e "s#SLUG_VALUE#${child}#g"
    if [[ -f "$child_zip" ]]; then
        style="$(unzip -p "$child_zip" "$child/style.css")"
        expect_state "child zip: files inside the theme folder" \
            "$child/functions.php $child/screenshot.png $child/style.css" "$(unzip -Z1 "$child_zip" | sort | tr '\n' ' ' | sed 's/ $//')"
        expect_state "child zip: style.css names the brand, the parent and the author" "yes" \
            "$(grep -q "Theme Name: ${brand}$" <<<"$style" && grep -q '^ \* Template: yootheme$' <<<"$style" && grep -q '^ \* Author: Acme E2E GmbH$' <<<"$style" && echo yes || echo no)"
        unzip -p "$child_zip" "$child/screenshot.png" >"$work/shot.png"
        expect_state "child zip: screenshot is the chosen image" "same" \
            "$(cmp -s "$work/shot.png" "$root/tests/e2e/assets/whitelabel-e2e-screenshot.png" && echo same || echo different)"

    fi
    if [[ -f "$child_zip" && "$target" == wordpress ]]; then # once: the activation is WordPress's and YOOtheme's code, and there is one such site
        echo "== WordPress: child theme (activation on a throwaway WordPress)"
        tw_cid="$(container wordpress-child)"
        # A new WordPress each time: nothing of an earlier run stays.
        compose exec -T db mariadb -uroot -plab-local -e 'DROP DATABASE IF EXISTS wordpress_child; CREATE DATABASE wordpress_child'
        docker exec "$tw_cid" rm -rf "$wp_plugin_dir" "/var/www/html/wp-content/themes/$child" /var/www/html/wp-content/uploads
        twp core install --url="$tw_base" --title=Throwaway --admin_user=admin \
            --admin_password=throwaway-local-123 --admin_email=admin@example.invalid --skip-email >/dev/null
        twp theme install /pkg/yootheme_wp.zip --force --activate >/dev/null
        twp eval 'set_theme_mod("config", wp_json_encode(["whitelabel_e2e_parent" => "E2E-PARENT"]));' >/dev/null
        docker cp "$root/dist/wordpress/$slug" "$tw_cid":"$wp_plugin_dir"
        docker cp "$child_zip" "$tw_cid":/var/www/html/child.zip
        docker exec "$tw_cid" chown -R 33:33 "$wp_plugin_dir" /var/www/html/child.zip
        docker exec "$tw_cid" apache2ctl graceful 2>/dev/null # forgets the PHP files of an earlier run
        twp plugin activate "$slug" >/dev/null
        twp option update whitelabel "{\"brand\":\"${brand}\"}" --format=json >/dev/null
        twp theme install /var/www/html/child.zip >/dev/null
        docker exec "$tw_cid" rm -f /var/www/html/child.zip
        twp theme activate "$child" >/dev/null
        # after_switch_theme fires on the next request: YOOtheme then copies the parent's theme mods.
        front="$(curl -s -o "$work/front.html" -w '%{http_code}' "$tw_base/")"
        tw_state="$(twp eval 'echo wp_json_encode(["stylesheet" => get_stylesheet(), "template" => get_template(), "name" => wp_get_theme()->get("Name"), "config" => json_decode((string) get_theme_mod("config", "{}"), true)["whitelabel_e2e_parent"] ?? null]);' | tail -1)"
        expect_state "throwaway: child theme active on YOOtheme" "$child|yootheme|$brand" \
            "$(json_field "$tw_state" stylesheet)|$(json_field "$tw_state" template)|$(json_field "$tw_state" name)"
        expect_state "throwaway: YOOtheme copied the theme settings to the child" "E2E-PARENT" "$(json_field "$tw_state" config)"
        expect_state "throwaway: front page renders with YOOtheme's assets" "200|yes" \
            "$front|$(grep -q 'wp-content/themes/yootheme/' "$work/front.html" && echo yes || echo no)"
        run child-throwaway.e2e.js wordpress-child-throwaway -e "s#BRAND_VALUE#${brand}#g" -e "s#SLUG_VALUE#${child}#g"
    fi
    if [[ ! -f "$child_zip" ]]; then
        result "child zip: downloaded" fail "no zip at $child_zip"
    fi

    echo "== WordPress: plugin off"
    # Verify, retry once, else abort.
    for _ in 1 2; do
        wp plugin deactivate "$slug" >/dev/null || true
        [[ "$(wp plugin get "$slug" --field=status | tail -1)" == inactive ]] && break
    done
    if [[ "$(wp plugin get "$slug" --field=status | tail -1)" != inactive ]]; then
        echo "e2e: plugin did not deactivate" >&2
        exit 2
    fi
    run inactive.e2e.js wordpress-inactive
    a11y off "$user" "$pass"

    echo "== WordPress: uninstall"
    before="$(wp_fixture leftovers)"
    wp plugin uninstall "$slug" --deactivate >/dev/null
    left="$(wp_fixture leftovers)"
    expect_state "uninstall: option and generated files removed" "false|false" "$(json_field "$left" option)|$(json_field "$left" dir)"
    # Only our key leaves YOOtheme's shared storage; every other entry stays.
    expect_state "uninstall: only our key removed from YOOtheme storage" \
        "true|false|$(( $(json_field "$before" storage_size) - 1 ))" "$(json_field "$before" storage)|$(json_field "$left" storage)|$(json_field "$left" storage_size)"
    echo
fi

if [[ "$platform" == joomla ]]; then
    j_cid="$(container "$target")"
    echo "== Joomla: build and install"
    docker cp "$root/dist/$slug-joomla-0.0.0-dev.zip" "$j_cid":/tmp/whitelabel-joomla.zip
    joomla_cli extension:install --path=/tmp/whitelabel-joomla.zip | grep -o 'Extension installed successfully' || { echo "e2e: Joomla install failed" >&2; exit 2; }
    docker exec "$j_cid" rm -f /tmp/whitelabel-joomla.zip
    docker cp "$root/tests/e2e/thirdparty" "$j_cid":/var/www/html/plugins/system/whitelabel/modules/e2e-thirdparty
    docker exec "$j_cid" chown -R www-data:www-data /var/www/html/plugins/system/whitelabel/modules/e2e-thirdparty
    info="$(joomla_fixture reset)"
    theme_id="$(json_field "$info" theme_id)"
    ext_id="$(json_field "$info" extension_id)"
    echo "theme style $theme_id, plugin $ext_id"
    echo

    run joomla-admin.e2e.js joomla-agency -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"

    j_pass="$(node -e 'process.stdout.write(require("crypto").randomBytes(18).toString("base64url") + "aA1")')"
    joomla_cli user:delete --username="$j_user" >/dev/null || true
    # Administrator group: may edit templates (opens the customizer), is not a Super User.
    joomla_cli user:add --username="$j_user" --name="White Label e2e" --password="$j_pass" \
        --email=whitelabel-e2e@example.invalid --usergroup=Administrator >/dev/null
    joomla_fixture news >/dev/null
    run joomla-client.e2e.js joomla-client -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#CLIENT_USER#${j_user}#" -e "s#CLIENT_PASSWORD#${j_pass}#"

    expect_state "client: YOOtheme's news modal was due on that visit" "true" "$(json_field "$(joomla_fixture state)" news_seen)"

    echo "== Joomla: save guard"
    joomla_fixture sentinel >/dev/null
    tamper_j=(-e "s#BASE_URL#JOOMLA_BASE#" -e "s#THEME_ID#${theme_id}#g")
    run tamper.e2e.js joomla-tamper-client "${tamper_j[@]}" -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#LEGIT_VALUE#client-change#" -e "s#LABEL#client#g" -e "s#EXPECT_KEY#absent#g"
    state="$(joomla_fixture state)"
    # The client has installer rights, so without the guard YOOtheme would write E2E-ATTACK to the update site.
    expect_state "guard: client cannot change protected keys or the update-site key" \
        "false|client-change|key=E2E-MARKER" "$(json_field "$state" webp)|$(json_field "$state" cmonitor)|$(json_field "$state" site_key)"
    expect_state "guard: client cannot change a third-party field in a hidden panel" "E2E-SENTINEL" "$(json_field "$state" thirdparty)"
    log_checks "$j_cid" joomla
    run tamper.e2e.js joomla-tamper-agency "${tamper_j[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-change#" -e "s#LABEL#agency control#g" -e "s#EXPECT_KEY#present#g"
    state="$(joomla_fixture state)"
    expect_state "guard: agency (control) changes protected keys and the update-site key" \
        "true|agency-change|key=E2E-ATTACK" "$(json_field "$state" webp)|$(json_field "$state" cmonitor)|$(json_field "$state" site_key)"
    expect_state "guard: agency (control) changes the third-party field" "E2E-ATTACK" "$(json_field "$state" thirdparty)"
    echo

    # Before the plugin-options tamper below: it leaves the plugin checked out by the client, which
    # keeps the agency out of the options form.
    echo "== Joomla: logo and icon"
    docker exec "$j_cid" mkdir -p /var/www/html/images/whitelabel-e2e
    for f in logo icon; do docker cp "$root/tests/e2e/assets/whitelabel-e2e-$f.png" "$j_cid":/var/www/html/images/whitelabel-e2e/$f.png; done
    docker exec "$j_cid" chown -R www-data:www-data /var/www/html/images/whitelabel-e2e
    joomla_fixture quickicon_on >/dev/null
    run joomla-images.e2e.js joomla-images -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"
    a11y on "$j_user" "$j_pass" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"
    joomla_fixture quickicon_off >/dev/null
    echo

    echo "== Joomla: saves outside the customizer"
    joomla_fixture sentinel >/dev/null
    style_j=(-e "s#THEME_ID#${theme_id}#g")
    run joomla-style-tamper.e2e.js joomla-style-client "${style_j[@]}" -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#LEGIT_VALUE#client-form#" -e "s#LABEL#client#g"
    state="$(joomla_fixture state)"
    expect_state "style form: client cannot change protected keys, legitimate change saved" \
        "false|E2E-SENTINEL|client-form" "$(json_field "$state" webp)|$(json_field "$state" thirdparty)|$(json_field "$state" cmonitor)"
    run joomla-style-tamper.e2e.js joomla-style-agency "${style_j[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-form#" -e "s#LABEL#agency control#g"
    state="$(joomla_fixture state)"
    expect_state "style form: agency (control) changes protected keys" \
        "true|E2E-ATTACK|agency-form" "$(json_field "$state" webp)|$(json_field "$state" thirdparty)|$(json_field "$state" cmonitor)"
    run joomla-plugin-tamper.e2e.js joomla-plugin-client -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#EXTENSION_ID#${ext_id}#g"
    state="$(joomla_fixture state)"
    expect_state "plugin options: hide_technical unchanged after the client's attempt" "1" "$(json_field "$state" hide_technical)"
    echo

    echo "== Joomla: plugin off"
    joomla_fixture disable >/dev/null # the Joomla 5.4 CLI has no extension:disable
    run joomla-inactive.e2e.js joomla-inactive
    joomla_fixture quickicon_on >/dev/null
    a11y off "$j_user" "$j_pass" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"
    joomla_fixture quickicon_off >/dev/null

    echo "== Joomla: uninstall"
    before="$(joomla_fixture storage)"
    joomla_cli extension:remove "$ext_id" >/dev/null
    left="$(joomla_fixture storage)"
    expect_state "uninstall: only our key removed from YOOtheme storage" \
        "true|false|$(( $(json_field "$before" storage_size) - 1 ))" "$(json_field "$before" storage)|$(json_field "$left" storage)|$(json_field "$left" storage_size)"
    if docker exec "$j_cid" test -e /var/www/html/cache/whitelabel; then
        result "uninstall: cache/whitelabel removed" fail "directory still present"
    else
        result "uninstall: cache/whitelabel removed" pass
    fi
    echo
fi

silent "$target" "in the browser" "$since"
exit "$failed"
