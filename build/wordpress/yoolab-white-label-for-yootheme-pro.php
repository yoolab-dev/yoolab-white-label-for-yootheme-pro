<?php
/**
 * Plugin Name: Yoolab White Label for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-white-label-for-yootheme-pro
 * Description: Shows your agency's brand instead of YOOtheme in the admin and hides technical panels from clients. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-white-label-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-white-label-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use WhiteLabel\Wordpress\OlderCopy;
use YOOtheme\Application;
use YOOtheme\Config;
use YOOtheme\Event;

use function YOOtheme\app;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-white-label-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-white-label-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/whitelabel-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/whitelabel-wordpress/src/Updates.php';
    (new \WhiteLabel\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-white-label-for-yootheme-pro',
        'yoolab-white-label-for-yootheme-pro',
        'Yoolab White Label for YOOtheme Pro',
    ))->register();
}

// Up to 0.4.0 the plugin lived in the folder "white-label", so WordPress lists both. This copy waits until
// the older one is deactivated, and keeps the settings when that one is deleted.
$white_label_older = __DIR__ . '/modules/whitelabel-wordpress/src/OlderCopy.php';
try {
    // Requiring a missing file ends the request; no catch would see it. The autoloader below reports it.
    if (is_file($white_label_older)) {
        require_once $white_label_older;
    }
} catch (\Throwable) { // cut short: reported below as well
}

if (class_exists(OlderCopy::class, false)) {
    add_action('pre_uninstall_plugin', [OlderCopy::class, 'beforeUninstall']);

    if (OlderCopy::isActive()) {
        add_action('admin_notices', [OlderCopy::class, 'notice']);
        add_action('network_admin_notices', [OlderCopy::class, 'notice']);

        return;
    }
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', static function (): void {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(Application::class, false)) {
        add_action('admin_notices', static function (): void {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab White Label for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-white-label-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    try {
        class_exists(OlderCopy::class, false) || throw new \RuntimeException('Missing file: OlderCopy.php');
        is_file(__DIR__ . '/modules/whitelabel/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/modules/whitelabel/autoload.php';

        Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    } catch (\Throwable $e) {
        // A damaged installation, an interrupted update for example: the site and the agency go on without the plugin.
        error_log('whitelabel ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        add_action('admin_notices', static function (): void {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab White Label could not start. YOOtheme shows its own name, and clients cannot save in the customizer until the plugin works again. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-white-label-for-yootheme-pro'),
                );
            }
        });

        // Nobody can check what a client saves now, so clients save no theme settings and do not get the API key.
        // Self-contained: no class of ours can be relied on here. The rules are those of WordpressPlatform and Settings::hides().
        $stored = get_option('whitelabel', []);
        $stored = is_array($stored) ? $stored : [];
        $hide = defined('WHITELABEL_HIDE_TECHNICAL') ? constant('WHITELABEL_HIDE_TECHNICAL') : $stored['hide_technical'] ?? true;
        $hide = $hide !== false && !(is_scalar($hide) && in_array(strtolower(trim((string) $hide)), ['0', 'false', 'no', 'off'], true));
        $agency = static function () use ($stored): bool {
            $capability = defined('WHITELABEL_AGENCY_CAP') ? constant('WHITELABEL_AGENCY_CAP') : $stored['agency_capability'] ?? 'manage_options';

            return is_string($capability) && current_user_can($capability);
        };
        $client = static fn(): bool => $hide && !$agency();
        Event::on('config.save', static fn(array $values): array => $client()
            ? throw new \YOOtheme\Http\Exception(503, __('White Label could not check this change, so nothing was saved. Please tell your agency.', 'yoolab-white-label-for-yootheme-pro'))
            : $values, 10);
        $key = static function () use ($client): void {
            $client() && app(Config::class)->del('customizer.config.yootheme_apikey');
        };
        add_action('admin_footer', $key, 9);
        add_action('wp_footer', $key, 4);
        add_filter('pre_update_option_whitelabel', static fn(mixed $value, mixed $old): mixed => (defined('WP_CLI') && WP_CLI) || $agency() ? $value : $old, 10, 2);
    }
}, 20);
