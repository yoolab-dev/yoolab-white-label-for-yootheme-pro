<?php

declare(strict_types=1);

// Runs one of the two entry files the way a damaged installation does (here the plugin's modules/ folder is not beside it),
// and prints for each saved value of hide_technical whether a client's save is refused. A program of its own, because a constant
// stays for the whole run: HideTechnicalTest starts it once for each constant.
//
// Usage: php damaged-installation.php <wordpress|joomla> <JSON list of saved values> [JSON value of the constant]

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use WhiteLabel\Tests\Support\JoomlaSite;
use YOOtheme\Event;
use YOOtheme\Http\Exception;

require_once __DIR__ . '/YoothemeFakes.php';
[, $cms, $values] = $argv;
if (isset($argv[3])) {
    define('WHITELABEL_HIDE_TECHNICAL', json_decode($argv[3], true, 8, JSON_THROW_ON_ERROR));
}
ini_set('error_log', '/dev/null'); // the entry files report the damage there

if ($cms === 'wordpress') {
    define('ABSPATH', __DIR__ . '/');

    function add_action(string $name, callable $callback, int $priority = 10, int $arguments = 1): void
    {
        $GLOBALS['actions'][$name][] = $callback;
    }

    function add_filter(string $name, callable $callback, int $priority = 10, int $arguments = 1): void {}

    function get_option(string $name, mixed $default = false): mixed
    {
        return $GLOBALS['saved'];
    }

    function current_user_can(string $capability): bool
    {
        return $capability === 'edit_theme_options';
    }

    function __(string $text, string $domain): string
    {
        return $text;
    }

    require dirname(__DIR__, 2) . '/build/wordpress/yoolab-white-label-for-yootheme-pro.php';
    $start = static fn() => $GLOBALS['actions']['after_setup_theme'][0]();
} else {
    require_once __DIR__ . '/JoomlaFakes.php';
    $start = static function (): void {
        JoomlaSite::open(JoomlaSite::CLIENT, $GLOBALS['saved']);
        Factory::getContainer()->set(DispatcherInterface::class, new class implements DispatcherInterface {
            public function addListener(string $event, callable $listener, int $priority = 0): bool
            {
                return true;
            }
        });
        (require dirname(__DIR__, 2) . '/build/joomla/services/provider.php')->register(Factory::getContainer());
        Factory::getContainer()->get(PluginInterface::class)->onAfterInitialise();
    };
}

$refused = [];
foreach (json_decode($values, true, 8, JSON_THROW_ON_ERROR) as $value) {
    $saved = ['hide_technical' => $value];
    Event::$listeners = [];
    $start();
    [[$event, $save]] = Event::$listeners;
    try {
        $save(['webp' => true]);
        $refused[] = false;
    } catch (Exception $e) {
        $refused[] = $e->getCode() === 503;
    }
}
echo json_encode($refused);
