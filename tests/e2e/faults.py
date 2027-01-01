#!/usr/bin/env python3
"""What clients can change, sent straight to the server, and what happens when the plugin breaks. Each file of the installed
copy is taken away or cut short, as an update that stopped halfway does, and some of its functions throw. Every time:
visitors get the page, the agency can save, and a client neither changes a protected setting nor receives the API key.
The same again with a constant nobody can read, which must not uncover the panels.
All of it is undone again, also when the script stops.

Usage: python3 tests/e2e/faults.py <wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all> [guard]
  (all: at the same time · guard: only the healthy plugin; run.sh runs it for each site in Chrome)
  Installs dist/'s zip of VERSION (default 0.0.0-dev) first.
"""

import json
import re
import signal
import subprocess
import sys
from pathlib import Path

if sys.argv[1:2] == ["all"]:
    sites = [subprocess.Popen([sys.executable, __file__, target, *sys.argv[2:]]) for target in ("wordpress", "joomla", "joomla54", "wordpress-php86", "joomla-php85")]
    signal.signal(signal.SIGTERM, lambda *_: [one.terminate() for one in sites])
    sys.exit(max(abs(one.wait()) for one in sites))

sys.path.insert(0, str(Path(__file__).parent))
import site_under_test as site  # noqa: E402
from site_under_test import (  # noqa: E402
    BRAND, CLIENT, ENTRY, JOOMLA, PLUGIN, TARGET, Session, check, cut_short, fixture, hide, inject, key_in, log_mark, php_log, protected, repair, server_switch,
    shell, yt)


def look(name, locked=False, refused=False, agency=True, brand=True):
    """locked: the plugin could not start; refused: a client's save is turned away, not only cleaned; agency: False when nobody can tell who saves,
    so that everyone counts as a client."""
    print(f"{TARGET}: {site.passed} passed, {site.failed} failed; next: {name}", file=sys.stderr, flush=True)
    fixture("sentinel")
    before = fixture("state")
    mark = log_mark()

    status, html = yt.Session.request(visitor, "/")
    check(f"{name}: visitors get the page", status == 200 and "</html>" in html and "injected fault" not in html, (status, html[-200:]))
    status, html = admin.request("/administrator/index.php" if JOOMLA else "/wp-admin/index.php")
    check(f"{name}: the agency's dashboard", status == 200 and "</html>" in html and (not locked or JOOMLA or "could not start" in html), (status, html[-200:]))

    status, html, data = client.open_customizer()
    check(f"{name}: a client opens the customizer", status == 200 and data, (status, html[-200:]))
    check(f"{name}: the API key is not in a client's page", not key_in(data, html), key_in(data, html))
    check(f"{name}: brand shown {brand}", (data.get("name") == BRAND) == brand, data.get("name"))
    if not locked and not re.search("from|isClient|prune", name):  # there nobody can tell who looks, or what to take out: the panels show, without the key
        check(f"{name}: a client sees no technical panel", "layout" in str(data.get("sections")) and not {"advanced", "api-key"} & set(data["panels"]), list(data.get("panels") or {}))
    config = data.get("config") or {}
    attack = {**config, "webp": True, "yootheme_apikey": "E2E-ATTACK", "cmonitor_api": f"client {name}"}
    status, body = client.save_config(attack)
    after = fixture("state")
    check(f"{name}: a client changes no protected setting", protected(after) == protected(before), (status, body, after))
    if locked or refused:
        check(f"{name}: a client's save is refused", status == 503 and after == before and "tell your agency" in body, (status, body, after))
    else:
        check(f"{name}: a client's own change is saved", status == 200 and after["cmonitor"] == f"client {name}", (status, body, after))
    fixture("sentinel")
    status, body = client.save_config({k: v for k, v in config.items() if k != "version"})
    yt.Session.request(visitor, "/")  # YOOtheme rewrites a config without version when it is read next
    after = fixture("state")
    check(f"{name}: a config without its version", status in (409, 503) and protected(after) == protected(before), (status, body, after))
    if JOOMLA:
        style_form(name)

    fixture("sentinel")
    status, html, data = admin.open_customizer()
    check(f"{name}: the agency opens the customizer", status == 200 and data, status)
    status, body = admin.save_config({**(data.get("config") or {}), "webp": True, "cmonitor_api": f"agency {name}"})
    after = fixture("state")
    if agency:
        check(f"{name}: the agency saves", status == 200 and after["webp"] is True and after["cmonitor"] == f"agency {name}", (status, body, after))
    else:
        check(f"{name}: the agency saves all but the protected settings", status == 200 and after["webp"] is False and after["cmonitor"] == f"agency {name}", (status, body, after))

    log = php_log(mark)
    if locked:
        check(f"{name}: the log says so", '"where":"boot"' in log, log[-300:])
    elif name not in ("healthy", MISTYPED, "repaired"):
        check(f"{name}: the log names it", '"event":"failed"' in log, log[-300:])
    check(f"{name}: no fatal error", "PHP Fatal" not in log, re.findall("PHP Fatal.*", log)[:1])
    ours = sorted({line[:300] for line in re.findall(r"PHP (?:Deprecated|Notice|Warning|Parse error|Recoverable fatal error):.*", log) if re.search("white.?label", line, re.I)})
    check(f"{name}: PHP reports nothing about the plugin", not ours, ours)
    check(f"{name}: no protected value in the log", "E2E-" not in log)


def style_form(name):
    """Joomla's own form for a template style, and the plugin's options: ways past the customizer."""
    fixture("sentinel")
    before = fixture("state")
    ways = {
        "changed settings": json.dumps({"webp": True, "cmonitor_api": f"form {name}"}),
        "no settings": None,
        "unreadable settings": "{",
        "a number for settings": "5",
    }
    for way, value in ways.items():
        opened, (status, _) = client.form("com_templates", "style", yt.STYLE, {"jform[params][config]": value}, "style.apply")
        yt.Session.request(visitor, "/")
        after = fixture("state")
        check(f"{name}: style form with {way}", opened and status in (200, 303) and protected(after) == protected(before), (opened, status, after))
    opened, (status, _) = client.form("com_templates", "style", yt.STYLE, {"jform[params][config]": None, "jform[params][config][webp]": "1"}, "style.apply")
    after = fixture("state")
    check(f"{name}: style form with a list for settings", opened and protected(after) == protected(before), (opened, status, after))
    status, html = yt.Session.request(visitor, "/")
    check(f"{name}: visitors get the page after it", status == 200, status)
    client.form("com_plugins", "plugin", EXTENSION, {"jform[params][hide_technical]": "0"}, "plugin.apply")
    check(f"{name}: a client cannot change the plugin's options", str(fixture("state")["hide_technical"]) == "1", fixture("state"))


MISTYPED = "a constant nobody can read"
site.copy_fixtures()
site.install()
repair()
server_switch(None)
info = fixture("reset")
if JOOMLA:
    yt.STYLE, EXTENSION = info["theme_id"], info["extension_id"]
password = site.prepare_client()
site.settings({"brand": BRAND, **({"hide_technical": "1", "hide_help": "1"} if JOOMLA else {})})
admin, client = Session("admin"), Session(CLIENT, password)
visitor = object.__new__(Session)
visitor.opener = yt.urllib.request.build_opener()

ADAPTER = "modules/whitelabel-joomla/src/JoomlaPlatform.php" if JOOMLA else "modules/whitelabel-wordpress/src/WordpressPlatform.php"
FAULTS = (  # file, function, what changes
    ("modules/whitelabel/src/SaveGuard.php", "apply", {"refused": True}),
    ("modules/whitelabel/src/ProtectedKeyStore.php", "merge", {"refused": True}),
    (ADAPTER, "storedThemeConfig", {"refused": True}),
    ("modules/whitelabel/src/Settings.php", "from", {"agency": False, "brand": False}),
    (ADAPTER, "isClient", {"agency": False}),
    ("modules/whitelabel/src/PanelFields.php", "keys", {}),
    ("modules/whitelabel/src/CustomizerPruner.php", "prune", {}),
    ("modules/whitelabel/src/Strings.php", "localized", {}),
    ("modules/whitelabel/src/LogoAssets.php", "script", {"brand": not JOOMLA}),  # WordPress takes the name from ThemeName too
    *((("modules/whitelabel-joomla/src/BrandLanguage.php", "ini", {}),) if JOOMLA else ()),
)
signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))  # so that a stopped run repairs the site too
try:
    site.look_at_files(every_request=True)
    look("healthy")
    # Nobody can tell what "sim" means, so it must not show clients the panels. A clear no does: then the constant is read at all.
    server_switch("sim")
    look(MISTYPED)
    hide("modules")
    look(f"without modules, and with {MISTYPED}", locked=True, brand=False)
    repair()
    server_switch("off")
    _, _, seen = client.open_customizer()
    check("a constant that says no: a client sees the technical panels", {"advanced", "api-key"} <= set(seen.get("panels") or {}), list(seen.get("panels") or {}))
    server_switch(None)
    if "guard" not in sys.argv[2:]:
        for file, function, changes in FAULTS:
            inject(file, function)
            look(f"fault in {Path(file).stem}::{function}", **changes)
            repair()
        # Updates.php is WordPress's update notice alone: without it the plugin works as before.
        files = [f for f in shell(f"cd {PLUGIN} && find modules -name '*.php' | sort").split() if not f.endswith("/Updates.php")]
        files += [ENTRY] if JOOMLA else []
        for file in [*files, "modules"]:
            hide(file)
            look(f"without {file}", locked=True, brand=False)
            repair()
        for file in files:
            cut_short(file)
            look(f"with half of {file}", locked=True, brand=False)
            repair()
        look("repaired")
finally:
    repair()
    server_switch(None)
    site.look_at_files(every_request=False)
    fixture("cleanup")
print(f"{TARGET} faults: {site.passed} passed, {site.failed} failed")
sys.exit(1 if site.failed else 0)
