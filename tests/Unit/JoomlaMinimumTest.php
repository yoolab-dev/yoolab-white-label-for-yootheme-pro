<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use WhiteLabel\Tests\Support\JoomlaSite;

require_once dirname(__DIR__) . '/Support/JoomlaFakes.php';

/** Which sites the Joomla installer lets in, and which the update file reaches: the two must name the same lines. */
beforeEach(function () {
    $container = new Container();
    (require dirname(__DIR__, 2) . '/build/joomla/script.php')->register($container);
    $this->script = $container->services[InstallerScriptInterface::class];
    JoomlaSite::open(null);
    // Joomla's own test: the pattern must match the start of the site's version (Updater\Adapter\ExtensionAdapter).
    $this->offered = function (string $file, string $joomla): bool {
        preg_match('/<targetplatform name="joomla" version="([^"]+)"/', (string) file_get_contents(dirname(__DIR__, 2) . '/bin/' . $file), $feed);

        return preg_match('/^' . $feed[1] . '/', $joomla) === 1;
    };
});

it('lets in the latest patch of every maintained line, and anything newer', function (string $joomla) {
    expect($this->script->lacks($joomla))->toBeNull();
})->with(['5.4.12', '5.4.13', '6.2.2', '6.2.3-rc1', '6.3.0-alpha2', '6.4.1', '7.0.0', '8.1.2']);

it('refuses a site below the minimum of its own line, and says what it runs and what it needs', function (string $joomla, string $needed) {
    expect($this->script->lacks($joomla))->toBe("Joomla {$needed} or newer (this site runs {$joomla})");
})->with([
    ['5.4.11', '5.4.12'], ['5.3.4', '5.4.12'], ['5.0.0', '5.4.12'],
    ['6.2.1', '6.2.2'], ['6.2.2-rc1', '6.2.2'], ['6.1.4', '6.2.2'], ['6.0.0', '6.2.2'],
    'a line that Joomla dropped' => ['4.4.14', '5.4.12'],
]);

it('installs nothing on a refused site, and tells the administrator why', function (string $type) {
    expect($this->script->preflight($type, new InstallerAdapter()))->toBeFalse();
    expect(Factory::getApplication()->messages)->toBe([['Yoolab White Label for YOOtheme Pro needs Joomla 5.4.12 or newer (this site runs ' . JVERSION . '). Nothing was installed.', 'error']]);
})->with(['install', 'update', 'discover_install']);

it('never stands in the way of an uninstall', function () {
    expect($this->script->lacks(JVERSION))->not->toBeNull(); // this site would be refused
    expect($this->script->preflight('uninstall', new InstallerAdapter()))->toBeTrue();
    expect(Factory::getApplication()->messages)->toBe([]);
});

it('is offered by the update file on the maintained lines, and on no other', function (string $file) {
    foreach ($this->script::JOOMLA as $minimum) {
        expect(($this->offered)($file, $minimum))->toBeTrue();
    }
    foreach (['5.4.20', '6.3.0', '6.4.5'] as $joomla) {
        expect(($this->offered)($file, $joomla))->toBeTrue();
    }
    // 7.0.0: the installer lets a new line in, the update file waits until a release was tested there.
    foreach (['4.4.14', '5.3.9', '5.40.0', '6.0.4', '6.1.4', '6.20.0', '7.0.0', '16.2.0'] as $joomla) {
        expect(($this->offered)($file, $joomla))->toBeFalse();
    }
})->with(['this release' => ['build.sh'], 'the last security release, which stays listed' => ['last-security-release.xml']]);

/** What the plugin leaves behind: its files in Joomla's cache, and its key among YOOtheme's data, never the rest of them. */
describe('an uninstall', function () {
    beforeEach(fn() => JoomlaSite::open(null));
    $read = "SELECT custom_data FROM #__extensions WHERE element = 'yootheme' AND folder = 'system'";

    it('takes its own key out of YOOtheme\'s data, and nothing else', function () use ($read) {
        $database = JoomlaSite::database(fn(): string => '{"whitelabel_protected_keys":["webp"],"library":{"a/b":"é"}}');

        expect($this->script->uninstall(new InstallerAdapter()))->toBeTrue()
            ->and($database->run)->toBe([$read, "UPDATE #__extensions SET custom_data = {{\"library\":{\"a/b\":\"é\"}}} WHERE element = 'yootheme' AND folder = 'system'"]);
    });

    it('writes nothing where that key is not', function (mixed $data) use ($read) {
        $database = JoomlaSite::database(fn(): mixed => $data);

        expect($this->script->uninstall(new InstallerAdapter()))->toBeTrue()->and($database->run)->toBe([$read]);
    })->with([['{"library":1}'], [''], [null], ['5']]);

    it('goes on without a database', function () {
        Factory::getContainer()->set(DatabaseInterface::class, new stdClass());

        expect($this->script->uninstall(new InstallerAdapter()))->toBeTrue();
    });
});
