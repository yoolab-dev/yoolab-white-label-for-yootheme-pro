#!/usr/bin/env python3
"""Does the installed plugin do its work? For upgrade.sh, which installs it and compares versions.

Usage: python3 tests/e2e/works.py <wordpress|joomla|joomla54> <prepare|brand|off>
  prepare: settings and a client, once · brand: the agency's name is shown and a client's save changes no protected setting
  off: YOOtheme's own name, no guard
"""

import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from site_under_test import (  # noqa: E402
    BRAND, CLIENT, JOOMLA, Session, copy_fixtures, fixture, key_in, prepare_client, protected, settings, yt)

mode = sys.argv[2]
copy_fixtures()
if mode == "prepare":
    fixture("reset")
    settings({"brand": BRAND, **({"hide_technical": "1", "hide_help": "1"} if JOOMLA else {})})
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
