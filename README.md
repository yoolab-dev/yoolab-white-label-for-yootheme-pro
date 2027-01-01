# Yoolab White Label for YOOtheme Pro

Shows your agency's brand instead of "YOOtheme" in the WordPress and Joomla admin and in the YOOtheme
customizer, and hides technical panels from clients. Open source (MIT).

**Website:** [yoolab.dev/plugins/white-label](https://yoolab.dev/plugins/white-label/) · **Guide:** [yoolab.dev/docs/white-label](https://yoolab.dev/docs/white-label/)

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum | Tested on |
|---|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) | 5.0.60 |
| WordPress | 7.2 | 7.2 |
| Joomla | 5.4.12 or 6.2.2 | 5.4.12, 6.2.2 |
| PHP | 8.4 | 8.4; also WordPress on 8.6 and Joomla 6 on 8.5 |

## Install and update

- **WordPress:** Plugins → Add New → Upload Plugin, choose `yoolab-white-label-for-yootheme-pro-wordpress-<version>.zip`, then
  activate. Set the brand under Settings → White Label.
- **Joomla:** System → Install → Extensions, upload `yoolab-white-label-for-yootheme-pro-joomla-<version>.zip`. The plugin is
  installed disabled: enable "System - Yoolab White Label for YOOtheme Pro" in System → Plugins and set the
  brand in its options.

New versions:
- **Joomla** offers them in the extension manager from 0.4.0 on. Coming from 0.3.2 or older, install
  the new zip over the old one once.
- **WordPress** shows them on the plugins screen from 0.6.0 on, with "update now" and automatic updates (off until you
  turn them on). Coming from 0.5.0 or older, upload the new zip over the old one once. The settings are kept.
- Neither CMS installs a file that does not match the checksum of the release. Check a download yourself: `SHA256SUMS`, or
  `gh attestation verify <file> --repo yoolab-dev/yoolab-white-label-for-yootheme-pro` (from 0.6.0).
- **WordPress, coming from 0.4.0 or older:** the plugin folder changed, so the older copy (folder
  `white-label`) shows as a second plugin. Activate the new one **first**, then deactivate and delete the
  older one. In that order the settings are kept; deleting the older one alone removes them.

Without YOOtheme Pro active, the plugin does nothing (WordPress shows an admin notice).

If a file of the plugin is missing or a part of it fails, the site and the agency go on, with YOOtheme's own name. Clients
cannot change protected settings: their save keeps the old values or is refused with a message. The PHP error log gets one
line that names the reason.

## What it does

| For | Change |
|---|---|
| Everyone | Customizer name, logo (with accessible name) and the "YOOtheme Help" string show the brand, in every locale YOOtheme ships (e.g. German: "Acme Hilfe"). Optional help URL. |
| Everyone | Optional **logo** image in place of the customizer sidebar logo (up to 40 px high; the brand stays its accessible name). |
| Everyone, WordPress | Admin menu item and admin bar button; optional **admin icon** for both. |
| Agency, WordPress | **Child theme** download: Appearance → Themes shows your brand, author and screenshot instead of YOOtheme. |
| Everyone, Joomla | Admin menu item (`mod_yootheme_link`) and the plugin name "System - YOOtheme Framework" in the Plugins and Extensions lists; optional **admin icon** for the menu item and the quick icon. |
| Clients only | API Key, Advanced (with Image Quality), System Check and About are removed from the customizer, and so are YOOtheme's help videos and links and the "What's New in YOOtheme Pro" window. |
| Clients only | **Save guard:** when a client saves, the keys owned by those panels are reset to their stored values. A tampered save request cannot change the API key or image settings, nor fields that other extensions add to those panels (e.g. YOOedge Images' `edge_images`). |

A **client** is a user who can open the customizer but is not the agency:

| | Can open the customizer | Agency (sees everything) |
|---|---|---|
| WordPress | `edit_theme_options` | `manage_options` (default) |
| Joomla | `core.edit` on `com_templates` | `core.admin`, i.e. Super Users (default) |

### Who can be a client

The plugin protects the agency's settings from users who can edit the theme. It cannot protect them
from users who can manage extensions, because those users can switch the plugin off. So a client must
**not** be able to install, activate or configure extensions:

- **WordPress:** give clients `edit_theme_options` without `activate_plugins`, `install_plugins` or
  `manage_options` (for example an Editor with that one extra capability).
- **Joomla:** the default Manager group can already open the customizer, because it may edit everywhere. It
  cannot manage extensions, so it can be a client. The Administrator group can manage extensions. For less
  access than a Manager has, create a group that may log in to the administrator and has `core.manage` and
  `core.edit` on Templates only. (The e2e suite uses the Administrator group, which also shows that the
  plugin refuses option changes from it; neither the Manager group nor that smaller group is covered by the suite.)
- In both cases, lock the critical settings with constants (below), at least `WHITELABEL_HIDE_TECHNICAL`.

**Known limit: scripts.** YOOtheme lets anyone who can open the customizer add JavaScript to the site
(Settings → Scripts, and code in builder elements). A client with bad intent could use it against the
agency's own logged-in session. Give customizer access only to clients you trust with the site's code.

## Settings

- WordPress: Settings → White Label (agency only).
- Joomla: System → Plugins → "System - Yoolab White Label for YOOtheme Pro" (Super Users).

**Languages:** English, Brazilian Portuguese, Spanish and German, in the language of the signed-in user.

**Logo and admin icon** come from the site's own media, never from a URL, so the admin makes no
third-party request:
- WordPress: chosen in the media library (the setting stores the attachment ID). PNG, JPEG, GIF or
  WebP; WordPress does not accept SVG uploads by default.
- Joomla: the plugin's image fields (a file under `images/`). SVG works too.
- The icon is used as a **mask**: only its shape counts, painted in the admin's text colour, so hover,
  active and dark colour schemes keep working. Use a square image with a transparent background.

**Child theme (WordPress):** Appearance → Themes reads the theme's own files, so the plugin cannot
rename YOOtheme there without breaking its updates. Instead, Settings → White Label builds a child
theme of YOOtheme named after the brand, with an optional author, author URL and screenshot:
1. Save the brand (and the child-theme fields), then click **Download child theme**.
2. Install the zip in Appearance → Themes → Add New → Upload Theme, and activate it.
3. On first activation YOOtheme copies the current theme settings, menus and widgets to the child, so
   the site stays the same. YOOtheme keeps updating as the parent theme.

The plugin never writes to `wp-content/themes` nor switches themes. The download is refused while a
theme folder with the same name exists. WordPress still shows "This is a child theme of YOOtheme" in
the theme details. Uninstalling the plugin leaves the child theme in place; it only needs YOOtheme.

Every field can be locked with constants: in `wp-config.php` on WordPress, and in `defines.php` /
`administrator/defines.php` on Joomla:

```php
define('WHITELABEL_NAME', 'Acme Studio');
define('WHITELABEL_HELP_URL', 'https://help.acme.example/');
define('WHITELABEL_HIDE_TECHNICAL', true);
define('WHITELABEL_HIDE_HELP', true);
define('WHITELABEL_AGENCY_CAP', 'manage_options'); // server-only; Joomla: an ACL action, e.g. 'core.admin'
define('WHITELABEL_LOGO', '42');                    // WordPress: attachment ID; Joomla: 'images/acme/logo.svg'
define('WHITELABEL_ICON', '43');                    // same format as WHITELABEL_LOGO
define('WHITELABEL_THEME_AUTHOR', 'Acme Studio');   // WordPress child theme
define('WHITELABEL_THEME_URI', 'https://acme.example/');
define('WHITELABEL_THEME_SCREENSHOT', '44');        // attachment ID
define('WHITELABEL_HIDE_SETTINGS', true);           // WordPress: hide the settings page entirely
```

`WHITELABEL_HIDE_TECHNICAL` shows clients the technical panels only for a clear no: `false`, `0`, `'0'`, `'false'`, `'no'` or
`'off'`. Any other value hides them, so a typing mistake uncovers nothing.

Not renamed, by design:
- folders, slugs, CSS prefixes and the update endpoint, because renaming them breaks updates;
- anything on the front end, because YOOtheme prints no "powered by";
- on Joomla, the template name in the Templates list (Joomla does not translate it) and the titles
  "YOOtheme - Default" and "YOOtheme Link" (database rows you rename once in the admin).

**How the guard works:**
- **Which keys:** when anyone opens the customizer, the plugin reads the hidden panels, including fields
  other extensions add at `customizer.init` priority -10 or higher, and stores their key names in
  YOOtheme's storage (in the database). The guard protects those keys plus a fixed list. An extension
  that adds fields at a priority below -15 is not seen.
- **Where:** YOOtheme's customizer save, and on Joomla also the template style form (`com_templates`).
- **The API key** is removed from the customizer data that a client's browser receives.
- **Settings:** only the agency can change the plugin's own settings (WordPress: also through
  `options.php`; Joomla: the plugin options form).

## Development

```bash
composer install && npm ci  # npm: axe-core for the browser checks, nothing of it is shipped
composer check          # Pint, PHPStan level 10 on both Joomla lines, Pest unit tests
composer mutate         # do the unit tests notice a wrong core? About half a minute, see below
bin/build.sh all 0.6.1  # dist/: both zips, their update files and SBOMs, SHA256SUMS; attach all of it to
                        # EVERY release (release.yml does); same commit, same bytes
bin/audit <dir>         # check an unpacked YOOtheme release before supporting it (exit 1 = drift)
tests/e2e/lab/setup.sh  # start the test sites (Docker) and install YOOtheme Pro on them
tests/e2e/run.sh        # browser checks on those sites; in Chrome also the line below
python3 tests/e2e/faults.py all # requests past the browser, and the plugin broken in every way (or one site, e.g. joomla54)
tests/e2e/upgrade.sh    # refused below the minimums, then over the last release, then an update offered and installed by the CMS
```

- **PHPStan** reads the CMSs' own code: WordPress from `php-stubs/wordpress-stubs`, Joomla's libraries of every line it still
  maintains through `bin/joomla-source.sh`, one run per line. Only YOOtheme's signatures are written by hand (`stubs/`).
- **A deprecation or a notice fails the unit tests**, on every PHP; CI also runs them on the newest one.
- **Mutation testing:** `composer mutate` changes the core, the two classes that decide who is a client, and the update notice
  one detail at a time, and runs the unit tests against each of some 980 changes. A run below the minimum in
  `tests/mutation/settings` fails: a change came without a test that would notice it going wrong. How to read it, and which
  changes are known to stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin
  code, and in CI in its own job.
- **At a release:** the WordPress version of `php-stubs/wordpress-stubs`, and the version and checksum of each Joomla line at the
  top of `bin/joomla-source.sh`. That script, the mutation runner and the tests of the update notice are the same files in every
  Yoolab plugin, generated from one source.

The lab (`tests/e2e/lab/`) is WordPress on port 8910, Joomla 6 on 8911 and Joomla 5.4 on 8912, all on PHP 8.4, and two sites
more on the newest PHP: WordPress on 8913 (PHP 8.6) and Joomla 6 on 8914 (PHP 8.5). Those two report deprecations and notices;
the official images hide them. It reads YOOtheme Pro from `../yootheme/yootheme_{wp,j}_<version>.zip` (not included; pick another
version with `YOOTHEME_VERSION`). Remove it with `tests/e2e/lab/compose.sh down -v`.

**Several suites at the same time.** `LANE=<1 to 9>` before any of these commands uses a copy of the whole lab, with its own
containers, databases and address: `LANE=2` is on `127.0.0.3`, same ports. So each browser and the upgrade test can have one.
Build once before they start (`bin/build.sh all 0.0.0-dev`) and give them `BUILT=1 VERSION=0.0.0-dev`, because they share
`dist/`. `LANE=2 tests/e2e/lab/compose.sh down -v` removes a copy.

`tests/e2e/run.sh [all|wordpress|joomla|joomla54|wordpress-php86|joomla-php85]` does the following on each site:
1. builds and installs the plugin;
2. runs the checks: agency, client (YOOtheme's news window due on
   that visit), a tampered save as client and the same as agency for control (including a field added by
   a stand-in third-party module, `tests/e2e/thirdparty/`), the API key kept out of the client's page, on
   Joomla the template style form and the plugin options, a German locale (WordPress), logo and admin
   icon, the WordPress child theme, plugin off, then uninstall;
   the settings with the keyboard alone, and the administrator, the customizer and the home page with axe-core and the
   Tab key as visitor, agency and client: with the plugin nothing may be worse than without it (`a11y.e2e.js`);
3. restores the theme config and, on Joomla, the YOOtheme update-site key and quick icon module, deletes
   the test user and images, and removes the plugin;
4. fails when PHP reported anything about the plugin meanwhile.

`BROWSER=firefox` or `webkit` needs a `PLAYWRIGHT_CLI` that drives it. The sites run at the same time. The child theme is
installed and activated on a **WordPress of its own** (port 8915), because that switches a site's theme; the run empties it
first. A script that returns no results at all (a stalled browser) is run once more and logged as `RETRY`;
assertion failures are never retried. When Chrome lost files of the lab because the machine's network changed
(any container that starts or stops does that), the site's run is void and starts again, three times at most.

### Supporting a new YOOtheme release

Unpack both packages and run `bin/audit` on each. It reports, as one JSON line per check:
- menu items and panels the plugin hides that no longer exist, and new sub-panels;
- theme config keys in the hidden panels that differ from `ProtectedKeys::CONFIG_KEYS`;
- translator keys containing "YOOtheme" that are neither replaced (`Strings::TEMPLATES`) nor
  reviewed (`Strings::LEFT_ALONE`);
- `customizer.init` and `config.save` listener priorities that would break the -15 / +10 assumptions;
- the markup the logo and icon CSS targets (`yo-sidebar-logo`, the WordPress menu item and admin bar
  node, Joomla's `yo-quicklink-*` classes);
- the setting that opens YOOtheme's news window (`customizer.news`);
- on WordPress, YOOtheme's copy of the theme settings to a new child theme (`CopyThemeConfig`).

It includes the release's `customizer.php`, so run it only on packages downloaded from YOOtheme.

Before pushing, also run:

```bash
opengrep scan --config p/php --config p/secrets --config p/xss --config p/owasp-top-ten \
  --config p/default --exclude vendor --exclude dist modules tests bin build
```

- `p/javascript` currently fails to load in opengrep 1.x (invalid YAML from the registry). `p/xss` and
  `p/owasp-top-ten` cover the JavaScript files instead.
- `p/default` reports known false positives, all reviewed:
  - `unlink-use` in `AtomicFile`, `SettingsPage` (the child-theme zip) and `uninstall.php`: each path is
    a temp file the plugin just created or a file it generated in its own folder;
  - `symfony-non-literal-redirect` in `SettingsPage` (the redirect always targets `admin_url()`);
  - `unlink-use` / `exec-use` in tests and e2e fixtures (temp dirs, the audit run).

`gitleaks` runs as a pre-commit hook (`.pre-commit-config.yaml`).

## Layout

```
modules/whitelabel/            core, platform-neutral (Settings, CustomizerPruner, PanelFields, SaveGuard, Strings, LogoAssets)
modules/whitelabel-wordpress/  WordPress adapter (platform, settings page, theme name)
modules/whitelabel-joomla/     Joomla adapter (platform, generated admin language file)
build/wordpress/               plugin entry and uninstall files
build/joomla/                  plugin manifest (options form), service provider, extension class, uninstall script
bin/                           build.sh, audit, joomla-source.sh (Joomla's code for PHPStan)
stubs/                         YOOtheme's signatures for PHPStan (no YOOtheme code)
tests/Unit/                    Pest, pure PHP
tests/mutation/                mutation testing: runner, minimum, known survivors
tests/Fixtures/release/        synthetic YOOtheme release layout for the audit tests
tests/e2e/                     playwright-cli checks + wp-cli and Joomla fixtures
```

## License

MIT (GPL-compatible, so it can be combined with WordPress and Joomla); see `LICENSE`. Releases up
to 0.3.1 were published under GPL-2.0-or-later and stay available under it. YOOtheme Pro is not
included; see `NOTICE`.
