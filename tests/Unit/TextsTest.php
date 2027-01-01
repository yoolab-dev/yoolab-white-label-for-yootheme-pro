<?php

declare(strict_types=1);

// The texts of the plugin in Brazilian Portuguese, Spanish and German: complete, and English when something is missing.

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Language;
use Joomla\DI\Container;
use WhiteLabel\Joomla\JoomlaPlatform;
use WhiteLabel\Listener\SaveListener;
use WhiteLabel\Strings;
use WhiteLabel\Tests\Support\FakePlatform;
use WhiteLabel\Tests\Support\JoomlaSite;
use WhiteLabel\Tests\Support\MemoryStorage;
use WhiteLabel\Texts;
use WhiteLabel\Wordpress\WordpressPlatform;
use YOOtheme\Http\Exception;

require_once __DIR__ . '/../Support/FakePlatform.php';
require_once __DIR__ . '/../Support/JoomlaFakes.php';
require_once __DIR__ . '/../Support/WordpressFakes.php';
require_once __DIR__ . '/../Support/YoothemeFakes.php';
require_once __DIR__ . '/../Support/language-files.php';

const ROOT = __DIR__ . '/../..';
const LANGUAGES = ROOT . '/modules/whitelabel/languages';

beforeEach(function () {
    $this->log = ini_set('error_log', '/dev/null');
});
afterEach(fn() => ini_set('error_log', (string) $this->log));

/** @return list<string> every text the plugin shows through Texts */
function ownTexts(): array
{
    return [SaveListener::REFUSED, SaveListener::OUTDATED, 'White Label: only the agency may change these settings.'];
}

it('picks the language file: the exact language, another region of it, or none', function (string $locale, ?string $expected) {
    $file = Texts::file($locale);

    expect($file === null ? null : basename($file))->toBe($expected);
})->with([
    ['pt_BR', 'pt_BR.json'],
    ['pt-BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['pt', 'pt_BR.json'],
    ['es_MX', 'es_ES.json'],
    ['es-ES', 'es_ES.json'],
    ['de_DE_formal', 'de_DE.json'],
    ['de-AT', 'de_DE.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../pt', null],
    ['pt/../../pt_BR', null],
    ["pt_BR\n", null],
    ['PT', null],
    ['', null],
]);

it('has every text of ours in every language, with the same placeholders and tags', function (string $language) {
    $strings = json_decode((string) file_get_contents(LANGUAGES . "/{$language}.json"), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($strings))->toEqualCanonicalizing(ownTexts());
    foreach ($strings as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('prefers the exact region to another one of the same language', function (string $region, string $expected) {
    // A language of this process alone: the runs of the mutation test use one folder at the same time.
    $language = 'q' . chr(97 + intdiv(getmypid(), 26) % 26) . chr(97 + getmypid() % 26);
    $files = [];
    foreach (['BA', 'BB'] as $known) {
        $files[] = $file = LANGUAGES . "/{$language}_{$known}.json";
        file_put_contents($file, json_encode(['One' => "One ({$known})"]));
    }
    try {
        expect(basename((string) Texts::file($language . $region)))->toBe("{$language}_{$expected}.json")
            ->and((new Texts($language . $region))->get('One'))->toBe("One ({$expected})");
    } finally {
        array_map(unlink(...), $files);
    }
})->with([['_BB', 'BB'], ['-BB', 'BB'], ['_BA', 'BA'], ['_BC', 'BA'], ['', 'BA']]);

it('stays English when a language file is damaged', function (string $content) {
    // A language of this process alone: the runs of the mutation test use one folder at the same time.
    $language = 'q' . chr(97 + intdiv(getmypid(), 26) % 26) . chr(97 + getmypid() % 26) . '_AA';
    $file = LANGUAGES . "/{$language}.json";
    file_put_contents($file, $content);
    try {
        expect((new Texts($language))->get('%s, 100', 'x'))->toBe('x, 100');
    } finally {
        unlink($file);
    }
})->with(['empty' => [''], 'cut short' => ['{"%s, 100": "x'], 'no map' => ['7'], 'not a text' => ['{"%s, 100": ["x"]}']]);

it('ships every WordPress text in every language, in the file WordPress reads', function (string $locale) {
    $texts = wordpressTexts(
        ROOT . '/build/wordpress/yoolab-white-label-for-yootheme-pro.php',
        ...(glob(ROOT . '/modules/whitelabel-wordpress/src/*.php') ?: []),
    );
    $file = ROOT . "/build/wordpress/languages/yoolab-white-label-for-yootheme-pro-{$locale}";
    $strings = poTexts("{$file}.po");

    expect(array_keys($strings))->toEqualCanonicalizing($texts);
    foreach ($strings as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
    $built = moTexts("{$file}.mo");
    ksort($built);
    ksort($strings);
    expect($built)->toBe($strings); // msgfmt ran after the last change
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('names every Joomla text in every language', function (string $tag, string $file) {
    $english = iniTexts(ROOT . "/build/joomla/language/en-GB/{$file}");
    $texts = iniTexts(ROOT . "/build/joomla/language/{$tag}/{$file}");

    expect($english)->not->toBe([])->and(array_keys($texts))->toBe(array_keys($english));
    foreach ($texts as $key => $text) {
        expect(trim($text))->not->toBe('', $key)->and(placeholders($text))->toBe(placeholders($english[$key]));
    }
})->with(['pt-BR', 'es-ES', 'de-DE'])->with(['plg_system_whitelabel.ini', 'plg_system_whitelabel.sys.ini']);

it('uses in Joomla only names the language files have, and has none in vain', function () {
    $options = iniTexts(ROOT . '/build/joomla/language/en-GB/plg_system_whitelabel.ini');
    $installer = iniTexts(ROOT . '/build/joomla/language/en-GB/plg_system_whitelabel.sys.ini');
    $source = '';
    foreach (['whitelabel.xml', 'script.php', 'services/provider.php'] as $file) {
        $source .= file_get_contents(ROOT . "/build/joomla/{$file}");
    }
    preg_match_all('/PLG_SYSTEM_WHITELABEL_\w+/', $source, $used);
    expect(array_keys($options + $installer))->toEqualCanonicalizing(array_values(array_unique($used[0])));

    // The installer has each English text a second time, for a package whose language files are missing.
    preg_match_all("/text\\('(\\w+)', '([^']+)'/", (string) file_get_contents(ROOT . '/build/joomla/script.php'), $own);
    expect($own[1])->toHaveCount(4)->and(array_intersect_key($installer, array_flip($own[1])))->toEqual(array_combine($own[1], $own[2]));
});

it('tells a client in the client\'s language why a save was refused', function (string $locale, string $expected) {
    $listener = new SaveListener(new FakePlatform(stored: new RuntimeException('no database'), locale: $locale), new MemoryStorage());

    expect(fn() => $listener->handle(['webp' => true]))->toThrow(Exception::class, $expected);
})->with([
    ['pt_BR', 'por isso nada foi salvo. Avise sua agência.'],
    ['es-ES', 'no se ha guardado nada. Avise a su agencia.'],
    ['de_AT', 'Bitte informieren Sie Ihre Agentur.'],
    ['fr_FR', SaveListener::REFUSED],
]);

it('refuses the save in English when nobody knows the language', function () {
    $listener = new SaveListener(new FakePlatform(stored: new RuntimeException('no database'), locale: new RuntimeException('no language')), new MemoryStorage());
    expect(fn() => $listener->handle(['webp' => true]))->toThrow(Exception::class, SaveListener::REFUSED);
});

it('knows the language of the signed-in user on both CMSs', function () {
    $GLOBALS['wp_site'] = ['locale' => 'de_DE'];
    JoomlaSite::open(JoomlaSite::CLIENT, language: new Language('pt-BR'));
    expect((new WordpressPlatform())->locale())->toBe('de_DE')->and((new JoomlaPlatform())->locale())->toBe('pt-BR');

    JoomlaSite::open(JoomlaSite::CLIENT); // a request that failed early has none
    expect((new JoomlaPlatform())->locale())->toBe('');
});

it('tells the administrator in their language why the installer refused', function () {
    $language = new Language('de-DE');
    $language->read(ROOT . '/build/joomla', 'plg_system_whitelabel.sys.ini'); // Joomla's installer does this before the script
    JoomlaSite::open(JoomlaSite::AGENCY, language: $language);
    (require ROOT . '/build/joomla/script.php')->register($container = new Container());

    expect($container->get(InstallerScriptInterface::class)->preflight('install', new InstallerAdapter()))->toBeFalse()
        ->and(Factory::getApplication()->messages)->toBe([['Yoolab White Label for YOOtheme Pro benötigt Joomla 5.4.12 oder neuer (diese Website nutzt ' . JVERSION . '). Es wurde nichts installiert.', 'error']]);
});

it('leaves the texts that carry the brand to the brand: none of ours has such a name', function () {
    expect(array_intersect(array_keys(Strings::TEMPLATES), ownTexts()))->toBe([]);
});
