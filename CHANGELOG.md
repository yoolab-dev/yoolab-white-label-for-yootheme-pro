# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German.** On a site whose administrator uses one of them, *Settings → White Label*
  (WordPress), the plugin options and the installer's messages (Joomla), the plugin's notices, and what a client reads
  when a save is refused are now in that language. The child theme's description is written in the language of whoever
  downloads it. Other regions, such as European Portuguese, Mexican Spanish, Austrian or formal German, get the same
  texts on WordPress; on Joomla only where a refused save is explained. Other languages stay in English, and so does the
  log. Your brand replaces the word "YOOtheme" as before.

## [0.6.1] - 2027-01-01

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7): only the newest WordPress version is supported from now on. A site
  below it keeps the version it has and gets no more updates of this plugin, security fixes included, until WordPress is
  updated. Joomla (5.4.12 on Joomla 5, 6.2.2 on Joomla 6) and PHP 8.4 stay.
- **Joomla:** the update is no longer offered to a site on Joomla 6.0 or 6.1, lines Joomla no longer maintains; such a site was
  offered it and then refused by the installer.
- Development: the code is checked against WordPress's and Joomla's own code, on both Joomla lines. `composer mutate` puts some
  980 small faults into the code, one at a time, and fails when the tests notice fewer than 90 % of them. The browser checks
  run on two more sites on the newest PHP, and use the keyboard and axe-core with and without the plugin. Nothing changes on
  your site.
- Development: the browsers and the upgrade test can run at the same time, each on its own copy of the lab (`LANE=<n>`).

### Fixed

- **Clients could see the technical panels after a typing mistake in `WHITELABEL_HIDE_TECHNICAL`**, the constant in
  `wp-config.php` or Joomla's `defines.php`. A value the plugin could not read, the word `'sim'` for example, counted as "no":
  clients saw the panels and the API key and could change those settings, and nothing said so. Now every value but a clear no
  hides the panels. **To show them to clients, write `false`**; `0`, `'0'`, `'false'`, `'no'` and `'off'` work too. An empty
  text (`''`) showed them until now and hides them from this version on. The switch in the plugin's own settings always saved a
  clear yes or no: nothing changes there.
- **Clients could see the technical panels** when another plugin had added a field without a name to one of them, or when the
  database refused to store the list of protected keys. The API key was kept out of their page and their saves could not change
  the protected settings, as always; the panels are hidden now too.
- **WordPress, Settings → White Label, for keyboard and screen reader:**
  - the buttons *Choose image* and *Remove* say which picture they are for: the logo, the admin icon or the screenshot;
  - after *Remove* the focus is on *Choose image*; it was lost, and the next Tab started at the top of the page;
  - the text below a field is read with the field, and the chosen picture has a name;
  - a value that is refused is named as in the form (*Help URL*, not `help_url`), and its field is marked.
- **WordPress:** a request that sent a list in the place of a text to the settings form ended in an error page. The field counts
  as empty now.

## [0.6.0] - 2026-12-30

**This version needs PHP 8.4 or newer.** On Joomla, look under *System → System Information*; on WordPress, under
*Tools → Site Health → Info → Server*. With PHP 8.3, ask your host to switch the site to 8.4 first. Until then your site
stays on 0.5.1, which keeps working but gets no more updates, security fixes included.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.5.1 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format) and a signed record of how it was built.

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **PHP 8.4 or newer is required** (it was 8.3). Neither CMS installs this version on an older PHP.
- **A fault in the plugin no longer reaches the site, nor the agency's settings.** After an interrupted update or an error
  in its code, pages, the dashboard and the customizer go on with YOOtheme's own name. A client's save then keeps the
  protected settings or is refused with a message, and the API key stays out of the client's page.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Fixed

- WordPress networks (multisite): uninstalling removes the plugin's data on every site, not only on the main one.
- **Joomla shows when an update fixes a vulnerability**, also to a site that skipped the release with the fix.

## [0.5.1] - 2026-12-30

### Security

- **A client could reset protected settings.** Two ways past the save guard are closed. They put a setting back to
  YOOtheme's default, WebP images for example; a client could neither choose a value for it nor read the API key:
  - a customizer save that named an older YOOtheme version, or none, made YOOtheme rewrite the settings after the guard
    had checked them. Such a save by a client is now refused, with a message to reload the page;
  - on Joomla, the template style form was not checked when it carried no readable settings. The protected ones now stay.
- **Joomla:** through the same form a client could store settings that YOOtheme cannot read, and every page of the site
  then answered with an error. They are now replaced by readable ones.

## [0.5.0] - 2026-12-24

### Changed

- **The plugin is now called Yoolab White Label for YOOtheme Pro** (on Joomla: System - Yoolab White
  Label for YOOtheme Pro). Nothing else changes in how it works.
  - **WordPress:** the folder and text domain are now `yoolab-white-label-for-yootheme-pro`, so an
    earlier copy (folder `white-label`) shows as a second plugin. Activate the new one **first**, then
    deactivate and delete the older one: the settings are kept. The new copy waits, and says so, while
    both are active.
  - **Joomla** updates in place and offers this version by itself from 0.4.0 on.
- Release files are named `yoolab-white-label-for-yootheme-pro-<cms>-<version>.zip`.
- The repository is now `yoolab-dev/yoolab-white-label-for-yootheme-pro`; the old links redirect.

## [0.4.0] - 2026-12-24

### Added

- **Joomla update notices:** the extension manager now offers new versions. Coming from 0.3.2 or older,
  install this zip over the old one once.
- **Joomla 5.4** support (5.4.12 or newer), next to Joomla 6.

### Changed

- **Requires PHP 8.3 or newer** (was 8.1). PHP 8.1 is out of support and 8.2 ends on 2026-12-31.
  WordPress refuses to activate the plugin on older PHP (`Requires PHP`); on Joomla the installer
  refuses to install or update it there.
- **Joomla 5.4.12 or 6.2.2 is the minimum:** the installer refuses older releases, which miss fixes for
  critical security flaws in Joomla itself.
- **YOOtheme Pro 5.0.60 is the declared minimum:** 5.0.0-5.0.59 let anyone run code on the server
  (CVE-2026-154967). The plugin does not block older versions.
- **Author:** now stated in the WordPress plugin header and the
  Joomla manifest, which showed no author before.
- The same commit now always builds the same zip files, with a `SHA256SUMS` file.

### Fixed

- Clients no longer see the "What's New in YOOtheme Pro" window, which YOOtheme opens for the first user
  who opens the customizer after an update. It follows the option that hides YOOtheme's help; the
  agency finds the news in Settings → About.
- Joomla 6: when a request fails before the plugin starts, Joomla's error page shows the original error
  again. The plugin's classes were not loaded yet, and that second error replaced it.

### Tests

- The e2e suite has its own lab (`tests/e2e/lab`) with WordPress, Joomla 6 and Joomla 5.4 on PHP 8.3.
- `bin/audit` checks the setting that opens YOOtheme's news window.

## [0.3.2] - 2026-12-11

### Changed

- **Licence:** MIT instead of GPL-2.0-or-later. Releases up to 0.3.1 keep their GPL-2.0-or-later grant.

## [0.3.1] - 2026-12-11

### Fixed

- WordPress child theme: when the zip cannot be written (temp directory missing or read-only), the
  download fails with its error message and an `ERROR` log line only, without a PHP warning first.

### Tests

- e2e covers the Joomla dashboard quick icon (YOOtheme's module is published only for that check).

## [0.3.0] - 2026-12-11

### Added

- **WordPress child theme:** Settings → White Label builds a child theme of YOOtheme named after the
  brand, with an optional author, author URL and screenshot, as a zip to install in Appearance → Themes.
  The Themes screen then shows the brand instead of YOOtheme; YOOtheme still updates as the parent
  and copies the site's theme settings, menus and widgets to the child on first activation. The plugin
  never installs or activates themes itself. New lock constants `WHITELABEL_THEME_AUTHOR`,
  `WHITELABEL_THEME_URI` and `WHITELABEL_THEME_SCREENSHOT`.
- `bin/audit` checks YOOtheme's child-theme config copy.

## [0.2.0] - 2026-12-11

### Added

- **Logo:** an image from the site's media replaces the customizer sidebar logo (up to 40 px high).
  The brand name stays its accessible name. Without a logo, the brand name shows as before.
- **Admin icon:** an image from the site's media replaces YOOtheme's icon, as a mask in the admin's
  text colour: on WordPress the admin menu item and the admin bar button, on Joomla the administrator
  menu item and the control-panel quick icon.
- WordPress picks both images in the media library; Joomla uses image fields. Only the site's own
  media is accepted, never a URL. New lock constants `WHITELABEL_LOGO` and `WHITELABEL_ICON`.
- `bin/audit` checks the markup the logo and icon depend on.

## [0.1.0] - 2026-12-11

First release, for WordPress and Joomla.

### Added

- **Rebranding** of the YOOtheme customizer for every user: customizer name, sidebar logo (with an
  accessible name), the "YOOtheme Help" string in every locale YOOtheme ships, and an optional help URL.
- **WordPress:** the admin menu item and the admin bar button show the brand. Settings live under
  Settings → White Label.
- **Joomla:** the admin menu item and the "System - YOOtheme Framework" plugin name show the brand.
  Settings live in the plugin's options form.
- **Client view:** users who can open the customizer but are not the agency no longer see API Key,
  Advanced (with Image Quality), System Check, About, or YOOtheme's help videos and links.
- **Save guard:** when a client saves, the settings of those hidden panels, including fields other
  extensions add to them, keep their stored values. A tampered save request cannot change them.
- **Locks:** every setting can be fixed with a `WHITELABEL_*` constant (`wp-config.php`, or Joomla's
  `defines.php`).
- **`bin/audit`:** checks a new YOOtheme release against the plugin's assumptions before you support it.
- **Security:** the YOOtheme API key is no longer sent to a client's browser; on Joomla, the template
  style form is guarded too, and only the agency can change the plugin's options (both CMSs).
- Uninstall removes the plugin's settings and generated files; the theme config is never touched.

Tested with YOOtheme Pro 5.0.56 on WordPress 7.1 and Joomla 6.2, PHP 8.4.
