<?php

declare(strict_types=1);

// The packages have no third-party code, so this replaces Composer's vendor/ folder.
spl_autoload_register(static function (string $class): void {
    foreach (['WhiteLabel\\Wordpress\\' => 'whitelabel-wordpress', 'WhiteLabel\\Joomla\\' => 'whitelabel-joomla', 'WhiteLabel\\' => 'whitelabel'] as $prefix => $module) {
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . "/{$module}/src/" . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short, and a guard that is missing
// must not be found out when a client saves. The entry files catch this and refuse what clients save.
(static function (): void {
    $joomla = defined('_JEXEC');
    $classes = [
        'WhiteLabel\\' => ['AtomicFile', 'Css', 'CustomizerPruner', 'Guard', 'IconAssets', 'Listener\\ApiKeyListener', 'Listener\\CustomizerListener',
            'Listener\\SaveListener', 'Log', 'LogoAssets', 'PanelFields', 'Platform', 'ProtectedKeyStore', 'ProtectedKeys', 'SaveGuard', 'Settings', 'Strings', 'Texts', 'Typed'],
        ...($joomla
            ? ['WhiteLabel\\Joomla\\' => ['BrandLanguage', 'JoomlaPlatform']]
            : ['WhiteLabel\\Wordpress\\' => ['AdminIcon', 'ChildTheme', 'SettingsPage', 'ThemeName', 'WordpressPlatform']]),
    ];
    foreach ($classes as $namespace => $names) {
        foreach ($names as $name) {
            class_exists($namespace . $name) || interface_exists($namespace . $name) || throw new RuntimeException("Missing file: {$name}.php");
        }
    }
    foreach (['whitelabel', $joomla ? 'whitelabel-joomla' : 'whitelabel-wordpress'] as $module) {
        $file = dirname(__DIR__) . "/{$module}/bootstrap.php";
        // Requiring a missing file ends the request; no catch would see it.
        is_file($file) && is_array(require $file) || throw new RuntimeException("Missing file: {$module}/bootstrap.php");
    }
})();
