"""One lab site as the tests see it: the installed plugin, its settings, faults in its files, the agency and a client."""

import json
import os
import secrets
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


def copy_fixtures():
    if JOOMLA:
        run("cp", str(HERE / "joomla-fixtures.php"), f"{TARGET}:/tmp/whitelabel-fixtures.php")
    else:
        run("cp", str(HERE / "fixtures.php"), "wordpress:/var/www/html/whitelabel-fixtures.php")


def install():
    kind = "joomla" if JOOMLA else "wordpress"
    package = HERE.parent.parent / f"dist/{SLUG}-{kind}-{VERSION}.zip"
    if JOOMLA:
        run("cp", str(package), f"{TARGET}:/var/www/html/tmp/whitelabel.zip")
        shell("chown www-data: tmp/whitelabel.zip")
        run("exec", "-T", "-u", "www-data", TARGET, "php", "cli/joomla.php", "extension:install", "--path=tmp/whitelabel.zip", "-n")
    else:
        run("cp", str(package), "wordpress:/var/www/html/whitelabel.zip")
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
    """Where the API key shows up, never the key itself: a failed check prints this."""
    config = data.get("config") if isinstance(data.get("config"), dict) else {}
    if config.get("yootheme_apikey"):
        return "in the settings sent to the page"
    return "in the page" if "E2E-" in html else ""


def protected(state):
    return {key: state.get(key) for key in ("webp", "apikey", "site_key")}


def prepare_client():
    """A new user who may open the customizer but is not the agency; returns the password."""
    if not JOOMLA:
        return fixture("client")["password"]
    password = secrets.token_urlsafe(18) + "aA1"
    cli = ("exec", "-T", "-u", "www-data", TARGET, "php", "cli/joomla.php")
    try:
        run(*cli, "user:delete", f"--username={CLIENT}", "-n")
    except RuntimeError:
        pass  # there was none
    # May edit templates and plugins, is not a Super User.
    run(*cli, "user:add", f"--username={CLIENT}", "--name=White Label e2e", f"--password={password}", "--email=whitelabel-e2e@example.invalid", "--usergroup=Administrator", "-n")
    return password


Session = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[TARGET]
