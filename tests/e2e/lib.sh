# shellcheck shell=bash disable=SC2034,SC2016
# Shared by images.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-white-label-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8910 [joomla]=http://localhost:8911 [joomla54]=http://localhost:8912)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
declare -A folder=([wordpress]="wp-content/plugins/$slug" [joomla]=plugins/system/whitelabel [joomla54]=plugins/system/whitelabel)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
prefix() { if [[ "$1" == wordpress ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { # <site> [statement]: the statement, or stdin; #__ is the site's prefix
    local statement="${2-}"
    [[ $# -gt 1 ]] || statement="$(cat)"
    compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${statement//#__/$(prefix "$1")}"
}
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

page_url() { [[ "$1" == wordpress ]] && echo "${base[$1]}/images-lab/" || echo "${base[$1]}/component/content/article/images-lab?catid=2"; }
get() { curl -sL -g --max-time 60 -w '\nstatus=%{http_code}' "$@"; }
count() { { grep -oE "$1" <<<"$2" || true; } | wc -l; }
# Whose addresses the page's images have: edge (Cloudflare), cache (one stable address each), native (YOOtheme's own) or mixed.
# "native" also stands for a page where YOOtheme already links the finished files.
kind() {
    local edge stable own
    edge="$(count '/cdn-cgi/image/' "$1")"
    stable="$(count '/yootheme/cache/[^" ,?]*\?src=[^" ]*hash=' "$1")"
    own="$(count '(/yootheme/cache/|yootheme=cache/|p=cache/)' "$1")"
    if ((edge > 0 && own == 0)); then echo edge
    elif ((edge == 0 && own > 0 && stable == own)); then echo cache
    elif ((edge == 0 && own > 0)); then echo native
    else echo "mixed ($edge edge, $stable stable, $own own)"; fi
}
shows() { # <html> <kind>: a whole page with its images, no fault visible
    has "$1" status=200 && has "$1" '</html>' && has "$1" PAGE-ALWAYS && [ "$(kind "$1")" = "$2" ] && lacks "$1" 'Fatal error' && lacks "$1" 'injected fault'
}
image_of() { # <site> <html>: the first image made by this server, as an address a browser would ask for
    local path
    path="$(grep -oE '(src|srcset|data-src)="[^" ]*(/yootheme/cache/|yootheme=cache/|p=cache/)[^" ]*' <<<"$2" | head -n 1 | cut -d'"' -f2 | sed 's/&amp;/\&/g')"
    [[ "$path" == http* ]] && echo "$path" || echo "${base[$1]}$path"
}
set_mode() { # <site> <''|test|on|cache|r2>: the setting as the customizer saves it
    if [[ "$1" == wordpress ]]; then
        wp eval "\$c = json_decode((string) get_theme_mod('config'), true) ?: []; \$c['white_label'] = '$2'; set_theme_mod('config', json_encode(\$c, JSON_UNESCAPED_SLASHES));" >/dev/null
    else
        compose exec -T -e MODE="$2" "$1" php -r '
            include "configuration.php"; $j = new JConfig; $db = new mysqli($j->host, $j->user, $j->password, $j->db);
            $row = $db->query("SELECT id, params FROM {$j->dbprefix}template_styles WHERE template = \"yootheme\" AND home = \"1\"")->fetch_assoc();
            $p = json_decode($row["params"], true); $c = json_decode($p["config"] ?? "{}", true) ?: [];
            $c["white_label"] = getenv("MODE"); $p["config"] = json_encode($c);
            $db->execute_query("UPDATE {$j->dbprefix}template_styles SET params = ? WHERE id = ?", [json_encode($p), $row["id"]]);'
        compose exec -T "$1" sh -c 'rm -rf cache/com_* cache/_system administrator/cache/_system'
    fi
}
fixtures() { # <site>: clean addresses, two pictures and a page of image elements
    local pictures=images
    [[ "$1" != wordpress ]] || pictures=wp-content/uploads
    if [[ "$1" == wordpress ]]; then
        wp option update permalink_structure '/%postname%/' >/dev/null
        compose exec -T wordpress sh -c 'printf "RewriteEngine On\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %%{REQUEST_FILENAME} !-f\nRewriteCond %%{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n" >.htaccess'
        wp rewrite flush >/dev/null
    else
        compose exec -T "$1" sh -c 'cp htaccess.txt .htaccess; chmod u+w configuration.php; sed -i "s/\$sef = .*/\$sef = true;/; s/\$sef_rewrite = .*/\$sef_rewrite = true;/" configuration.php; chown www-data: .htaccess configuration.php'
    fi
    # shellcheck disable=SC2016 # PHP code
    compose exec -T -e FOLDER="$pictures" "$1" php -r '
        @mkdir(getenv("FOLDER"), 0755, true);
        foreach (["lab-wide.jpg" => [1600, 900], "lab-tall.png" => [900, 1400]] as $name => [$w, $h]) {
            $i = imagecreatetruecolor($w, $h);
            for ($x = 0; $x < $w; $x += 20) { imagefilledrectangle($i, $x, 0, $x + 19, $h, imagecolorallocate($i, $x % 255, 90, 160)); }
            str_ends_with($name, "png") ? imagepng($i, getenv("FOLDER") . "/$name") : imagejpeg($i, getenv("FOLDER") . "/$name");
        }'
    compose exec -T "$1" sh -c "chown -R www-data: '$pictures'"
    python3 -I "$here/pages.py" "$1" | sql "$1"
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/plugin-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/plugin-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress ]]; then
        wp plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'whitelabel' AND folder = 'system'"
    fi
}
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>: the web server's and PHP's log
now() { date -u +%FT%TZ; }
