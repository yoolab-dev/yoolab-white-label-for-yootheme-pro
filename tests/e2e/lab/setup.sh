#!/usr/bin/env bash
# Starts the e2e lab and installs YOOtheme Pro on its five sites, and on the one for the child theme. Safe to run again: what is there already stays.
# Needs yootheme_{wp,j}_<version>.zip, see compose.sh.
#
# Usage: [YOOTHEME_VERSION=5.0.60] [LANE=<n>] tests/e2e/lab/setup.sh   (LANE: a copy, see compose.sh)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
packages="$(./compose.sh zips)"
host="$([[ -n "${LANE:-}" ]] && echo "127.0.0.$((LANE + 1))" || echo localhost)"
for cms in wp j; do
    if [[ ! -f "$packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" ]]; then
        echo "lab: missing $packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" >&2
        exit 2
    fi
done

wait_for() { # <url>
    for _ in $(seq 60); do
        [[ "$(curl -sL -o /dev/null -w '%{http_code}' "$1")" == 200 ]] && return
        sleep 2
    done
    echo "lab: $1 does not answer" >&2
    exit 2
}

# YOOtheme opens "What's new" over the customizer the first time anybody looks at it on a site, and never again. The suites
# need the customizer as it is every other day.
open_once() { # <service> [YOOtheme's style, Joomla]
    python3 -c 'import sys; sys.path.insert(0, ".."); import site_under_test as site; site.yt.STYLE = sys.argv[2]; sys.exit(site.Session("admin").open_customizer()[0] != 200)' "$1" "${2:-0}"
}

wordpress() { # <service> <port> <its wp-cli>
    wp() { ./compose.sh exec -T "$cli" wp "$@" 2>/dev/null; }
    local cli="$3"
    wait_for "http://$host:$2/wp-login.php"
    wp core is-installed || wp core install --url="http://$host:$2" --title="White Label Lab" \
        --admin_user=admin --admin_password=yootheme-local-123 --admin_email=admin@example.test --skip-email
    [[ "$(wp theme get yootheme --field=version) $(wp theme get yootheme --field=status)" == "$YOOTHEME_VERSION active" ]] \
        || wp theme install /pkg/yootheme_wp.zip --force --activate >/dev/null
    [[ "$1" == wordpress-child ]] || open_once "$1" # that site starts from nothing each time
    echo "lab: $1 WordPress $(wp core version), YOOtheme $(wp theme get yootheme --field=version), PHP $(./compose.sh exec -T "$1" php -r 'echo PHP_VERSION;')"
}

joomla() { # <service> <port> <database>
    local prefix style
    sql() { ./compose.sh exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }
    wait_for "http://$host:$2/administrator/index.php"
    prefix="$(./compose.sh exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    # The Joomla 6 CLI refuses packages outside the site root.
    if ! ./compose.sh exec -T "$1" grep -q "<version>$YOOTHEME_VERSION</version>" templates/yootheme/templateDetails.xml 2>/dev/null; then
        ./compose.sh cp "$packages/yootheme_j_$YOOTHEME_VERSION.zip" "$1:/var/www/html/tmp/yootheme_j.zip" 2>/dev/null
        ./compose.sh exec -T "$1" chown www-data:www-data tmp/yootheme_j.zip
        ./compose.sh exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/yootheme_j.zip -n >/dev/null
        ./compose.sh exec -T "$1" rm -f tmp/yootheme_j.zip
    fi
    sql "$3" "UPDATE ${prefix}template_styles SET home = IF(template = 'yootheme', '1', '0') WHERE client_id = 0"
    # A new Joomla signs up for automated updates when its dashboard is first opened. joomla.org refuses this address, Joomla
    # switches them off, and the dashboard shows another message from then on: off from the start, and nothing is sent.
    sql "$3" "UPDATE ${prefix}extensions SET params = JSON_SET(params, '$.autoupdate', 0, '$.autoupdate_status', 0) WHERE element = 'com_joomlaupdate'"
    style="$(sql "$3" "SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
    open_once "$1" "$style"
    echo "lab: $1 $(./compose.sh exec -T -u www-data "$1" php cli/joomla.php --version -n | tr -d '\n'), YOOtheme $(./compose.sh exec -T "$1" php -r 'echo simplexml_load_file("templates/yootheme/templateDetails.xml")->version;'), style $style, PHP $(./compose.sh exec -T "$1" php -r 'echo PHP_VERSION;')"
}

mkdir -p ../../../dist # or Docker creates it for the mount, owned by root
./compose.sh up -d --build --wait db >/dev/null 2>&1
./compose.sh exec -T db mariadb -uroot -plab-local -e 'CREATE DATABASE IF NOT EXISTS wordpress86; CREATE DATABASE IF NOT EXISTS wordpress_child' # Joomla's image makes its own
./compose.sh up -d --build --wait wordpress wp-cli joomla joomla54 wordpress-php86 wp-cli-php86 joomla-php85 wordpress-child wp-cli-child >/dev/null 2>&1
pids=()
wordpress wordpress 8910 wp-cli & pids+=($!)
wordpress wordpress-php86 8913 wp-cli-php86 & pids+=($!)
wordpress wordpress-child 8915 wp-cli-child & pids+=($!)
joomla joomla 8911 joomla6 & pids+=($!)
joomla joomla54 8912 joomla54 & pids+=($!)
joomla joomla-php85 8914 joomla85 & pids+=($!)
failed=0
for pid in "${pids[@]}"; do wait "$pid" || failed=1; done
exit "$failed"
