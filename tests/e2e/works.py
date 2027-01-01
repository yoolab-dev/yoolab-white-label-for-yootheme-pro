#!/usr/bin/env python3
"""Does the installed plugin do its work? For upgrade.sh, which installs it and compares versions, and for a load test.

Usage: python3 tests/e2e/works.py <a site of the lab> <settings|brand|off|prepare|address>
  settings: the agency's name, once · brand: that name is shown and a client's save changes no protected setting
  off: YOOtheme's own name, no guard
  prepare: what a load test needs, once: name and icon, a client, and a way in for it (below)
  address: the pages a load test asks for, one in a line. Visitors never see this plugin's work, so they are pages of somebody
    who works on the site. WordPress: the front page and a post with the admin bar. Joomla: the administrator's sign-in page
    and the dashboard. Each of them names the agency or carries its icon, and runs all that a visitor's page runs.
"""

import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from site_under_test import (  # noqa: E402
    BRAND, CLIENT, HERE, JOOMLA, TARGET, Session, copy_fixtures, fixture, inside, key_in, prepare_client, protected, run, settings, shell, yt)

mode = sys.argv[2]
if mode not in ("settings", "brand", "off", "prepare", "address"):
    sys.exit(__doc__)
# A load test sends addresses, no cookies. So a request with ?e2e=client counts as the signed-in client's. Only here: the lab
# answers on this machine alone, and its passwords are in this repository.
DOOR = "administrator/defines.php" if JOOMLA else "wp-content/mu-plugins/whitelabel-e2e-client.php"
OPEN = {
    "wordpress": "<?php add_filter('determine_current_user', fn($id) => ($_GET['e2e'] ?? '') === 'client' ? get_user_by('login', '{user}')->ID ?? $id : $id, 99);",
    "joomla": "<?php if (($_GET['e2e'] ?? '') === 'client') {{ $_COOKIE['{name}'] = '{value}'; }}",
}


def image(name):
    """One of the test pictures in the site's media, as the settings name it."""
    if JOOMLA:
        shell("mkdir -p images/whitelabel-e2e")
        run("cp", str(HERE / f"assets/whitelabel-e2e-{name}.png"), f"{TARGET}:/var/www/html/images/whitelabel-e2e/{name}.png")
        shell("chown -R www-data: images/whitelabel-e2e")
        return f"images/whitelabel-e2e/{name}.png"
    files = [f"whitelabel-e2e-{one}.png" for one in ("logo", "icon", "screenshot")]
    for file in files:
        run("cp", str(HERE / "assets" / file), f"{TARGET}:/var/www/html/{file}")
    found = fixture("media")[name]
    shell('rm -f "$@"', *files)
    return str(found)


if mode == "address":
    try:
        inside("test", "-f", DOOR)
    except RuntimeError:
        print(f"works: {TARGET} is not ready, run tests/e2e/works.py {TARGET} prepare first", file=sys.stderr)
        sys.exit(2)
    print("\n".join(Session.BASE + page for page in (("/administrator/index.php", "/administrator/index.php?e2e=client") if JOOMLA else ("/?e2e=client", "/?p=1&e2e=client"))))
    sys.exit(0)
copy_fixtures()
if mode in ("settings", "prepare"):
    fixture("reset")
    settings({"brand": BRAND, **({"icon": image("icon")} if mode == "prepare" else {}), **({"hide_technical": "1", "hide_help": "1"} if JOOMLA else {})})
    if mode == "prepare":
        password = prepare_client()
        cookie = next(iter(Session(CLIENT, password).jar)) if JOOMLA else None  # Joomla: the client's session, good for 15 minutes after each request
        way = OPEN["joomla"].format(name=cookie.name, value=cookie.value) if cookie else OPEN["wordpress"].format(user=CLIENT)
        shell('mkdir -p "$(dirname "$1")" && printf "%s" "$2" >"$1"', DOOR, way)
    sys.exit(0)
if JOOMLA:
    yt.STYLE = fixture("info")["theme_id"]
_, _, data = Session("admin").open_customizer()
if mode == "off":
    sys.exit(0 if data and data.get("name") != BRAND else f"name: {data.get('name')}")
client = Session(CLIENT, prepare_client())
fixture("sentinel")
before = fixture("state")
_, html, seen = client.open_customizer()
status, body = client.save_config({**seen["config"], "webp": True, "yootheme_apikey": "E2E-ATTACK", "cmonitor_api": "works"})
after = fixture("state")
ok = data.get("name") == BRAND and not key_in(seen, html) and status == 200 and after["cmonitor"] == "works" and protected(after) == protected(before)
sys.exit(0 if ok else f"name {data.get('name')}, save {status} {body[:200]}, {before} -> {after}")
