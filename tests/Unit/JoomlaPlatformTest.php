<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use WhiteLabel\Joomla\JoomlaPlatform;
use WhiteLabel\ProtectedKeys;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Tests\Support\JoomlaSite;
use YOOtheme\Config;

require_once dirname(__DIR__) . '/Support/JoomlaFakes.php';
require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';

afterEach(function () {
    Uri::$root = '/joomla';
    unset($GLOBALS['yootheme_test'], $GLOBALS['joomla_constants']);
});

describe('who is who', function () {
    it('tells clients, the agency and everybody else apart', function (?array $allowed, array $options, bool $client, bool $agency) {
        JoomlaSite::open($allowed, $options);
        $platform = new JoomlaPlatform();

        expect([$platform->isClient(), $platform->isAgency()])->toBe([$client, $agency]);
    })->with([
        'a client' => [JoomlaSite::CLIENT, [], true, false],
        'the agency' => [JoomlaSite::AGENCY, [], false, true],
        'an editor of articles' => [['core.edit@com_content'], [], false, false],
        'edit rights on everything are not those on templates' => [['core.edit@'], [], false, false],
        'nobody known yet' => [null, [], false, false],
        'another permission makes the agency' => [['core.edit@com_templates', 'agency.manage@'], ['agency_capability' => 'agency.manage'], false, true],
        'then a super user without it is a client' => [JoomlaSite::AGENCY, ['agency_capability' => 'agency.manage'], true, false],
    ]);
});

describe('the settings', function () {
    it('are the options of the plugin, read once', function () {
        JoomlaSite::open(null, ['brand' => 'Acme', 'hide_help' => '0']);
        $platform = new JoomlaPlatform();
        $settings = $platform->settings();
        JoomlaSite::open(null, ['brand' => 'Other']);

        expect([$settings->brand, $settings->hideHelp, $settings->hideTechnical, $settings->agencyCapability, $settings->locked])->toBe(['Acme', false, true, 'core.admin', []])
            ->and($platform->settings())->toBe($settings);
    });

    it('can be locked by the server', function () {
        $constants = [
            'WHITELABEL_NAME' => 'Acme', 'WHITELABEL_HELP_URL' => 'https://a.example/', 'WHITELABEL_HIDE_TECHNICAL' => true, 'WHITELABEL_HIDE_HELP' => false,
            'WHITELABEL_AGENCY_CAP' => 'agency.manage', 'WHITELABEL_LOGO' => 'images/logo.png', 'WHITELABEL_ICON' => 'images/icon.svg',
        ];
        $GLOBALS['joomla_constants'] = $constants + ['WHITELABEL_THEME_AUTHOR' => 'the child theme is for WordPress'];
        JoomlaSite::open(JoomlaSite::AGENCY, ['hide_technical' => '0', 'brand' => 'Client']);
        $fields = ['brand', 'help_url', 'hide_technical', 'hide_help', 'agency_capability', 'logo', 'icon'];
        $platform = new JoomlaPlatform();

        expect(JoomlaPlatform::locks())->toBe(array_combine($fields, array_values($constants)))
            ->and($platform->settings()->locked)->toBe($fields)
            ->and([$platform->settings()->brand, $platform->settings()->hideTechnical])->toBe(['Acme', true])
            ->and([$platform->isClient(), $platform->isAgency()])->toBe([true, false]);
    });

    it('protect the panels when the options are missing or cannot be read', function (?string $params) {
        JoomlaSite::open(null, null);
        \Joomla\CMS\Plugin\PluginHelper::$plugin = $params === null ? null : (object) ['params' => $params];
        $settings = (new JoomlaPlatform())->settings();

        expect([$settings->brand, $settings->hideTechnical, $settings->agencyCapability])->toBe(['', true, 'core.admin']);
    })->with(['no row' => [null], 'nothing saved' => [''], 'cut short' => ['{"hide_technical":'], 'not a list' => ['5']]);
});

describe('YOOtheme\'s data outside the customizer', function () {
    beforeEach(fn() => JoomlaSite::open(null));

    it('reads the protected keys from YOOtheme\'s storage', function (mixed $storage, array $more) {
        $database = JoomlaSite::database(fn(): mixed => $storage);
        $expected = [...ProtectedKeys::CONFIG_KEYS, ...$more];
        sort($expected);

        expect(JoomlaPlatform::protectedKeys())->toBe($expected)
            ->and($database->run)->toBe(["SELECT custom_data FROM #__extensions WHERE element = 'yootheme' AND folder = 'system'"]);
    })->with([
        'with keys' => [json_encode([ProtectedKeyStore::STORAGE_KEY => ['edge_images'], 'x' => 1]), ['edge_images']],
        'without' => ['{"x":1}', []], 'empty' => ['', []], 'no row' => [null, []], 'not a list' => ['5', []],
    ]);

    it('reads the settings of one style, or of the site\'s own', function (int $id, string $where) {
        $database = JoomlaSite::database(fn(): string => (string) json_encode(['config' => '{"webp":true}']));

        expect(JoomlaPlatform::styleConfig($id))->toBe(['webp' => true])
            ->and($database->run)->toBe(["SELECT params FROM #__template_styles WHERE {$where} LIMIT 0, 1"]);
    })->with([
        [9, 'id = {9}'], [1, 'id = {1}'],
        [0, "client_id = 0 AND template = 'yootheme' ORDER BY home DESC, id"], [-1, "client_id = 0 AND template = 'yootheme' ORDER BY home DESC, id"],
    ]);

    it('finds no settings in a style without any', function (mixed $params) {
        JoomlaSite::database(fn(): mixed => $params);

        expect(JoomlaPlatform::styleConfig(9))->toBe([]);
    })->with([[null], [''], ['5'], ['{}'], ['{"config":"5"}'], ['{"config":{"webp":true}}'], ['{"config":"{"}']]);

    it('reads the style that YOOtheme has open', function () {
        $GLOBALS['yootheme_test'][Config::class] = new Config(['theme.id' => '9']);
        $database = JoomlaSite::database(fn(): string => (string) json_encode(['config' => '{"webp":true}']));

        expect((new JoomlaPlatform())->storedThemeConfig())->toBe(['webp' => true])->and($database->run[0])->toContain('id = {9}');
    });

    it('fails, and guesses nothing, when Joomla has no database', function () {
        Factory::getContainer()->set(DatabaseInterface::class, new stdClass());

        expect(fn() => JoomlaPlatform::protectedKeys())->toThrow(UnexpectedValueException::class, 'Joomla has no database')
            ->and(fn() => JoomlaPlatform::styleConfig(0))->toThrow(UnexpectedValueException::class);
    });
});

it('gives the address of an image of the site, and of no other file', function () {
    @mkdir(JPATH_ROOT . '/images/my brand', 0o777, true);
    file_put_contents(JPATH_ROOT . '/images/my brand/logo.png', 'x');
    try {
        expect((new JoomlaPlatform())->imageUrl('images/my brand/logo.png'))->toBe('/joomla/images/my%20brand/logo.png')
            ->and((new JoomlaPlatform())->imageUrl('images/gone.png'))->toBe('');
        Uri::$root = '/';
        expect((new JoomlaPlatform())->imageUrl('images/my brand/logo.png'))->toBe('/images/my%20brand/logo.png');
    } finally {
        unlink(JPATH_ROOT . '/images/my brand/logo.png');
        rmdir(JPATH_ROOT . '/images/my brand');
        rmdir(JPATH_ROOT . '/images');
        rmdir(JPATH_ROOT);
    }
});

it('keeps its files in Joomla\'s cache folder', function () {
    expect((new JoomlaPlatform())->cacheDir())->toBe(JPATH_ROOT . '/cache/whitelabel');
});
