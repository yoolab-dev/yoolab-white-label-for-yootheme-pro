#!/usr/bin/env python3
"""What clients can change, sent straight to the server, and what happens when the plugin breaks. Each file of the installed
copy is taken away or cut short, as an update that stopped halfway does, and some of its functions throw. Every time:
visitors get the page, the agency can save, and a client neither changes a protected setting nor receives the API key.
All of it is undone again, also when the script stops.

Usage: python3 tests/e2e/faults.py <wordpress|joomla|joomla54> [guard]   (guard: only the healthy plugin)
  Installs dist/'s zip of VERSION (default 0.0.0-dev) first.
"""

import json
import os
import re
import secrets
import signal
import subprocess
import sys
import time
from datetime import datetime, timezone
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

HERE = Path(__file__).parent
TARGET = sys.argv[1]
JOOMLA = TARGET != "wordpress"
VERSION = os.environ.get("VERSION", "0.0.0-dev")
SLUG = "yoolab-white-label-for-yootheme-pro"
PLUGIN = "plugins/system/whitelabel" if JOOMLA else f"wp-content/plugins/{SLUG}"
ENTRY = "src/Extension/WhiteLabel.php"
BRAND = "Acme Faults"
CLIENT = "whitelabel_e2e_client"
passed = failed = 0


def check(name, ok, detail=""):
    global passed, failed
    if ok:
        passed += 1
    else:
        failed += 1
        print(f"FAIL  {TARGET} {name}  -> {str(detail)[:400]}", flush=True)


def run(*args, **options):
    done = subprocess.run([str(HERE / "lab/compose.sh"), *args], capture_output=True, text=True, **options)
    if done.returncode:
        raise RuntimeError(f"{args}: {done.stdout[-400:]} {done.stderr[-600:]}")
    return done.stdout


def shell(script, *args):
    return run("exec", "-T", TARGET, "sh", "-c", script, "sh", *args)


def wp(*args):
    return run("run", "--rm", "-T", "wp-cli", "wp", *args)


def fixture(mode):
    if JOOMLA:
        out = shell('php /tmp/whitelabel-fixtures.php "$1"', mode)
    else:
        out = wp("eval-file", "whitelabel-fixtures.php", mode)
    return json.loads(out.strip().splitlines()[-1])


def install():
    kind = "joomla" if JOOMLA else "wordpress"
    package = HERE.parent.parent / f"dist/{SLUG}-{kind}-{VERSION}.zip"
    if JOOMLA:
        run("cp", str(package), f"{TARGET}:/var/www/html/tmp/whitelabel.zip")
        run("cp", str(HERE / "joomla-fixtures.php"), f"{TARGET}:/tmp/whitelabel-fixtures.php")
        shell("chown www-data: tmp/whitelabel.zip")
        run("exec", "-T", "-u", "www-data", TARGET, "php", "cli/joomla.php", "extension:install", "--path=tmp/whitelabel.zip", "-n")
    else:
        run("cp", str(package), "wordpress:/var/www/html/whitelabel.zip")
        run("cp", str(HERE / "fixtures.php"), "wordpress:/var/www/html/whitelabel-fixtures.php")
        wp("plugin", "install", "/var/www/html/whitelabel.zip", "--force", "--activate")


def settings(values):
    """The plugin's own settings, as saved by the agency."""
    if JOOMLA:
        code = r"""include 'configuration.php'; $c = new JConfig; $d = new mysqli($c->host, $c->user, $c->password, $c->db);
            $d->execute_query("UPDATE {$c->dbprefix}extensions SET params = ?, enabled = 1, checked_out = NULL WHERE type = 'plugin' AND folder = 'system' AND element = 'whitelabel'", [$argv[1]]);"""
        run("exec", "-T", TARGET, "php", "-r", code, json.dumps(values))
    else:
        wp("option", "update", "whitelabel", json.dumps(values), "--format=json")


def log_mark():
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def php_log(since):
    time.sleep(1)  # Docker collects the output with a delay
    return subprocess.run([str(HERE / "lab/compose.sh"), "logs", "--no-log-prefix", "--since", since, TARGET], capture_output=True, text=True).stdout


def repair():
    shell(f"find {PLUGIN} -depth -name '*.fault' | while read -r f; do rm -rf \"${{f%.fault}}\"; mv \"$f\" \"${{f%.fault}}\"; done")


def hide(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault"', file)


def cut_short(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault" && head -c $(($(wc -c <"{PLUGIN}/$1.fault") / 2)) "{PLUGIN}/$1.fault" >"{PLUGIN}/$1"', file)


def inject(file, function):
    code = r"""[, $file, $function] = $argv;
        $code = preg_replace("/(function {$function}\([^{;]*\{)/", "$1 throw new \\Error('injected fault');", file_get_contents($file), 1, $n);
        $n === 1 || exit(1);
        rename($file, "$file.fault"); file_put_contents($file, $code);"""
    run("exec", "-T", TARGET, "php", "-r", code, f"{PLUGIN}/{file}", function)


def key_in(data, html):
    key = (data.get("config") or {}).get("yootheme_apikey") if isinstance(data.get("config"), dict) else None
    return key or ("E2E-" in html and "E2E- in the page")


def look(name, locked=False, refused=False, agency=True, brand=True):
    """locked: the plugin could not start; refused: a client's save is turned away, not only cleaned; agency: it can save."""
    print(f"{passed} passed, {failed} failed; next: {name}", file=sys.stderr, flush=True)
    time.sleep(3)  # OPcache looks at files again every 2 s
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
        check(f"{name}: nothing of the agency's is lost", status == 503 and after["webp"] is False, (status, body, after))

    log = php_log(mark)
    if locked:
        check(f"{name}: the log says so", '"where":"boot"' in log, log[-300:])
    elif name != "healthy" and name != "repaired":
        check(f"{name}: the log names it", '"event":"failed"' in log, log[-300:])
    check(f"{name}: no fatal error", "PHP Fatal" not in log, re.findall("PHP Fatal.*", log)[:1])
    check(f"{name}: no protected value in the log", "E2E-" not in log)


def protected(state):
    return {key: state.get(key) for key in ("webp", "apikey", "site_key")}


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


Session = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[TARGET]
install()
repair()
info = fixture("reset")
if JOOMLA:
    yt.STYLE, EXTENSION = info["theme_id"], info["extension_id"]
    password = secrets.token_urlsafe(18) + "aA1"
    cli = ("exec", "-T", "-u", "www-data", TARGET, "php", "cli/joomla.php")
    try:
        run(*cli, "user:delete", f"--username={CLIENT}", "-n")
    except RuntimeError:
        pass  # there was none
    # May edit templates and plugins, is not a Super User.
    run(*cli, "user:add", f"--username={CLIENT}", "--name=White Label e2e", f"--password={password}", "--email=whitelabel-e2e@example.invalid", "--usergroup=Administrator", "-n")
else:
    password = fixture("client")["password"]
settings({"brand": BRAND, **({"hide_technical": "1", "hide_help": "1"} if JOOMLA else {})})
admin, client = Session("admin"), Session(CLIENT, password)
visitor = object.__new__(Session)
visitor.opener = yt.urllib.request.build_opener()

ADAPTER = "modules/whitelabel-joomla/src/JoomlaPlatform.php" if JOOMLA else "modules/whitelabel-wordpress/src/WordpressPlatform.php"
FAULTS = (  # file, function, what changes
    ("modules/whitelabel/src/SaveGuard.php", "apply", {"refused": True}),
    ("modules/whitelabel/src/ProtectedKeyStore.php", "merge", {"refused": True}),
    (ADAPTER, "storedThemeConfig", {"refused": True}),
    ("modules/whitelabel/src/Settings.php", "from", {"refused": True, "agency": False, "brand": False}),
    (ADAPTER, "isClient", {"refused": True, "agency": False}),
    ("modules/whitelabel/src/PanelFields.php", "keys", {}),
    ("modules/whitelabel/src/CustomizerPruner.php", "prune", {}),
    ("modules/whitelabel/src/Strings.php", "localized", {}),
    ("modules/whitelabel/src/LogoAssets.php", "script", {"brand": False}),
    *((("modules/whitelabel-joomla/src/BrandLanguage.php", "ini", {}),) if JOOMLA else ()),
)
signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))  # so that a stopped run repairs the site too
try:
    look("healthy")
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
    fixture("cleanup")
print(f"{TARGET} faults: {passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
