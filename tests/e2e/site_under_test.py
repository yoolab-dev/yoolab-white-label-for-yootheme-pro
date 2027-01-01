"""One lab site as the tests see it: the installed plugin, its settings, faults in its files, the agency and a client."""

import json
import os
import secrets
import subprocess
import sys
import time
from functools import cache
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

HERE = Path(__file__).parent
TARGET = sys.argv[1]
JOOMLA = not TARGET.startswith("wordpress")  # a name that starts with it is a WordPress site, any other a Joomla site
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


def command(*args):
    done = subprocess.run(args, capture_output=True, text=True)
    if done.returncode:
        raise RuntimeError(f"{args}: {done.stdout[-400:]} {done.stderr[-600:]}")
    return done.stdout


def run(*args):
    return command(str(HERE / "lab/compose.sh"), *args)


@cache
def container(service):
    return run("ps", "-q", service).strip() or sys.exit(f"lab: {service} is not running (start it with tests/e2e/lab/setup.sh)")


def inside(*args, service=TARGET, user=""):
    """Runs a command in a container of the lab; Docker itself needs half the time `compose exec` does, and there are a thousand of them."""
    return command("docker", "exec", "--user", user, container(service), *args)


def shell(script, *args):
    return inside("sh", "-c", script, "sh", *args)


def wp(*args):
    return inside("wp", *args, service=TARGET.replace("wordpress", "wp-cli"))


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
        run("cp", str(HERE / "fixtures.php"), f"{TARGET}:/var/www/html/whitelabel-fixtures.php")


def install():
    kind = "joomla" if JOOMLA else "wordpress"
    package = HERE.parent.parent / f"dist/{SLUG}-{kind}-{VERSION}.zip"
    if JOOMLA:
        run("cp", str(package), f"{TARGET}:/var/www/html/tmp/whitelabel.zip")
        shell("chown www-data: tmp/whitelabel.zip")
        inside("php", "cli/joomla.php", "extension:install", "--path=tmp/whitelabel.zip", "-n", user="www-data")
    else:
        run("cp", str(package), f"{TARGET}:/var/www/html/whitelabel.zip")
        wp("plugin", "install", "/var/www/html/whitelabel.zip", "--force", "--activate")


def settings(values):
    """The plugin's own settings, as saved by the agency."""
    if JOOMLA:
        code = r"""include 'configuration.php'; $c = new JConfig; $d = new mysqli($c->host, $c->user, $c->password, $c->db);
            $d->execute_query("UPDATE {$c->dbprefix}extensions SET params = ?, enabled = 1, checked_out = NULL WHERE type = 'plugin' AND folder = 'system' AND element = 'whitelabel'", [$argv[1]]);"""
        inside("php", "-r", code, json.dumps(values))
    else:
        wp("option", "update", "whitelabel", json.dumps(values), "--format=json")


def server_switch(value):
    """WHITELABEL_HIDE_TECHNICAL, in the file where an agency writes it; None takes it out."""
    if JOOMLA:
        file = "administrator/defines.php"
        shell(f"rm -f {file}" if value is None else f"printf '%s' \"<?php define('WHITELABEL_HIDE_TECHNICAL', '{value}');\" >{file}")
    elif value is not None:
        wp("config", "set", "WHITELABEL_HIDE_TECHNICAL", value, "--type=constant")
    elif "WHITELABEL_HIDE_TECHNICAL" in shell("cat wp-config.php"):
        wp("config", "delete", "WHITELABEL_HIDE_TECHNICAL", "--type=constant")


def log_mark():
    """Writes a line of its own into the site's log."""
    line = f"e2e-mark-{secrets.token_hex(8)}"
    shell('echo "$1" >/proc/1/fd/2', line)
    return line


def php_log(start):
    """What was logged since that line. Docker collects the output with a delay: a second line, written now, shows that nothing is missing."""
    end = log_mark()
    for _ in range(200):
        done = subprocess.run(["docker", "logs", "--since", "10m", container(TARGET)], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=True)
        if start in done.stdout and end in done.stdout:
            return done.stdout.split(start, 1)[1].split(end, 1)[0]
        time.sleep(0.05)
    raise RuntimeError("the site's log does not show the lines written into it")


def look_at_files(every_request):
    """PHP looks at changed files every 2 s, and faults.py changes them all the time. Everything else runs with that default, as real sites do:
    it counts in the load test and in an update."""
    ini = "/usr/local/etc/php/conf.d/zz-e2e.ini"
    shell(f"echo opcache.revalidate_freq=0 >{ini}" if every_request else f"rm -f {ini}")
    shell("apache2ctl graceful 2>/dev/null")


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
    inside("php", "-r", code, f"{PLUGIN}/{file}", function)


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
    try:
        inside("php", "cli/joomla.php", "user:delete", f"--username={CLIENT}", "-n", user="www-data")
    except RuntimeError:
        pass  # there was none
    # May edit templates and plugins, is not a Super User.
    inside("php", "cli/joomla.php", "user:add", f"--username={CLIENT}", "--name=White Label e2e", f"--password={password}",
           "--email=whitelabel-e2e@example.invalid", "--usergroup=Administrator", "-n", user="www-data")
    return password


Session = yt.JoomlaSession if JOOMLA else yt.Session
Session.BASE = f"http://localhost:{yt.PORTS[TARGET]}"
