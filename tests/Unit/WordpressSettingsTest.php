<?php

declare(strict_types=1);

use WhiteLabel\Settings;
use WhiteLabel\Tests\Support\ErrorLog;
use WhiteLabel\Tests\Support\RequestEnd;
use WhiteLabel\Wordpress\SettingsPage;
use WhiteLabel\Wordpress\WordpressPlatform;

require_once dirname(__DIR__) . '/Support/WordpressFakes.php';

/** WordPress: who is a client, who may change the settings, and what the form may leave behind. */
beforeEach(function () {
    $this->log = new ErrorLog();
    $GLOBALS['wp_site'] = ['can' => ['edit_theme_options', 'manage_options'], 'nonce' => 'whitelabel_save', 'images' => [7 => 'https://site.example/logo.png', 9 => false]];
    $this->platform = new WordpressPlatform();
    $this->page = new SettingsPage($this->platform);
    $this->save = function (array $post): string {
        $_POST = $post;
        try {
            $this->page->save();
        } catch (RequestEnd $end) {
            return $end->getCode() . ' ' . $end->getMessage();
        }
        throw new LogicException('save() ends the request');
    };
});
afterEach(function () {
    $this->log->close();
    unset($GLOBALS['wp_site']);
    $_POST = [];
});

describe('the platform', function () {
    it('tells clients from the agency', function (array $can, array $options, bool $client) {
        $GLOBALS['wp_site'] = ['can' => $can, 'options' => ['whitelabel' => $options]];

        expect($this->platform->isClient())->toBe($client);
    })->with([
        'a client' => [['edit_theme_options'], [], true],
        'the agency' => [['edit_theme_options', 'manage_options'], [], false],
        'an author' => [['edit_posts'], [], false],
        'an administrator who is not the agency' => [['edit_theme_options', 'manage_options'], ['agency_capability' => 'manage_network'], true],
    ]);

    it('reads the settings once, until they are saved', function () {
        $GLOBALS['wp_site']['options']['whitelabel'] = ['brand' => 'Acme'];
        expect($this->platform->settings()->brand)->toBe('Acme');
        $GLOBALS['wp_site']['options']['whitelabel'] = ['brand' => 'New'];
        expect($this->platform->settings()->brand)->toBe('Acme');
        $this->platform->refresh();
        expect($this->platform->settings()->brand)->toBe('New');
    });

    it('protects the panels when the option is damaged', function () {
        $GLOBALS['wp_site']['options']['whitelabel'] = 'x';

        expect([$this->platform->settings()->hideTechnical, $this->platform->settings()->agencyCapability])->toBe([true, 'manage_options']);
    });

    it('lets wp-config.php lock every field', function () {
        $constants = [
            'WHITELABEL_NAME' => 'Acme', 'WHITELABEL_HELP_URL' => 'https://a.example/', 'WHITELABEL_HIDE_TECHNICAL' => true, 'WHITELABEL_HIDE_HELP' => false,
            'WHITELABEL_AGENCY_CAP' => 'manage_network', 'WHITELABEL_LOGO' => 7, 'WHITELABEL_ICON' => 8, 'WHITELABEL_THEME_AUTHOR' => 'Acme GmbH',
            'WHITELABEL_THEME_URI' => 'https://b.example/', 'WHITELABEL_THEME_SCREENSHOT' => 9,
        ];
        $GLOBALS['wp_site'] = ['can' => ['edit_theme_options', 'manage_options'], 'constants' => $constants + ['WHITELABEL_OTHER' => 1], 'options' => ['whitelabel' => ['hide_technical' => false]]];

        expect(WordpressPlatform::locks())->toBe(array_combine(Settings::fields(), array_values($constants)))
            ->and($this->platform->settings()->locked)->toBe(Settings::fields())
            ->and($this->platform->settings()->hideTechnical)->toBeTrue()
            ->and($this->platform->isClient())->toBeTrue();
    });

    it('reads the stored theme settings', function (mixed $stored, array $expected) {
        $GLOBALS['wp_site']['mods'] = ['config' => $stored];

        expect($this->platform->storedThemeConfig())->toBe($expected);
    })->with([['{"webp":true}', ['webp' => true]], ['{"a":{"b":1}}', ['a' => ['b' => 1]]], ['', []], ['{', []], [['webp' => true], []], [null, []]]);

    it('gives the address of an image of the media library, and of nothing else', function (string $ref, string $url) {
        expect($this->platform->imageUrl($ref))->toBe($url);
    })->with([['7', 'https://site.example/logo.png'], ['8', ''], ['9', ''], ['', ''], ['0', ''], ['7x', ''], ['x7', ''], ['images/logo.png', '']]);

    it('keeps its files in the uploads folder', function () {
        expect($this->platform->cacheDir())->toBe('/site/uploads/whitelabel');
    });
});

describe('the stored option', function () {
    it('is changed by the agency only', function (array|Throwable $can, string $kept) {
        $GLOBALS['wp_site']['can'] = $can;

        expect($this->page->guardOption('new', 'old'))->toBe($kept);
    })->with([
        'the agency' => [['manage_options'], 'new'],
        'a client' => [['edit_theme_options'], 'old'],
        'after a fault' => [new RuntimeException('database is gone'), 'old'],
    ]);

    it('names the one who tried, and no value', function () {
        $GLOBALS['wp_site']['can'] = [];
        $this->page->guardOption(['brand' => 'Evil'], []);

        expect($this->log->events())->toBe([['plugin' => 'whitelabel', 'level' => 'WARN', 'event' => 'settings_change_refused', 'user' => 42]]);
    });
});

describe('the form', function () {
    it('is for the agency, with its nonce', function (array $site, string $answer) {
        $GLOBALS['wp_site'] = $site;

        expect(($this->save)(['brand' => 'Evil']))->toBe($answer)->and($GLOBALS['wp_site'])->not->toHaveKey('options');
    })->with([
        'a client' => [['can' => ['edit_theme_options'], 'nonce' => 'whitelabel_save'], '403 died: You are not allowed to do this.'],
        'the nonce of the other form' => [['can' => ['manage_options'], 'nonce' => 'whitelabel_child_theme'], '403 died: expired'],
    ]);

    it('stores every field, without slashes and markup', function () {
        $answer = ($this->save)([
            'brand' => ' O\\\'Neill <b>Studio</b> ', 'help_url' => ' https://help.example/ ', 'hide_help' => '1', 'logo' => '7', 'icon' => '7',
            'theme_author' => 'O\\\'Neill', 'theme_uri' => ' https://acme.example/ ', 'theme_screenshot' => '7', 'agency_capability' => 'read',
        ]);

        expect($answer)->toBe('302 redirect: /wp-admin/options-general.php?page=whitelabel&whitelabel=saved')
            ->and($GLOBALS['wp_site']['options']['whitelabel'])->toBe([
                'brand' => 'O\'Neill Studio', 'help_url' => 'https://help.example/', 'hide_technical' => false, 'hide_help' => true, 'logo' => '7', 'icon' => '7',
                'theme_author' => 'O\'Neill', 'theme_uri' => 'https://acme.example/', 'theme_screenshot' => '7',
            ])
            ->and($GLOBALS['wp_site']['autoload'])->toBe(['whitelabel' => false])
            ->and($this->platform->settings()->brand)->toBe('O\'Neill Studio');
    });

    it('takes a list in the place of a text for an empty field, not for a fault', function (string $field) {
        $GLOBALS['wp_site']['options']['whitelabel'] = [$field => 'old', 'agency_capability' => 'manage_options'];

        expect(($this->save)([$field => ['x']]))->toStartWith('302 ')->and($GLOBALS['wp_site']['options']['whitelabel'][$field])->toBe('');
    })->with(['brand', 'help_url', 'logo', 'icon', 'theme_author', 'theme_uri', 'theme_screenshot']);

    it('keeps what was stored where a value is refused, and says which', function () {
        $GLOBALS['wp_site']['options']['whitelabel'] = ['help_url' => 'https://old.example/', 'logo' => '7', 'agency_capability' => 'manage_options'];
        $answer = ($this->save)(['brand' => 'Acme', 'help_url' => 'http://new.example/', 'logo' => '8', 'icon' => 'https://cdn.example/x.png']);

        expect($answer)->toBe('302 redirect: /wp-admin/options-general.php?page=whitelabel&whitelabel=invalid')
            ->and($GLOBALS['wp_site']['options']['whitelabel'])->toMatchArray(['brand' => 'Acme', 'help_url' => 'https://old.example/', 'logo' => '7', 'agency_capability' => 'manage_options'])
            ->and($GLOBALS['wp_site']['options']['whitelabel'])->not->toHaveKey('icon')
            ->and($GLOBALS['wp_site']['transients'])->toBe(['whitelabel_error_42' => ['help_url', 'icon', 'logo']])
            ->and($this->log->events()[0])->toMatchArray(['event' => 'settings_saved', 'rejected' => ['help_url', 'icon', 'logo'], 'user_id' => 42]);
    });
});

describe('the page', function () {
    beforeEach(function () {
        $this->page = new SettingsPage($this->platform);
        $this->open = function (array $get = []): Dom\HTMLDocument {
            $_GET = $get;
            ob_start();
            try {
                $this->page->render();
            } finally {
                $html = (string) ob_get_clean();
                $_GET = [];
            }

            return Dom\HTMLDocument::createFromString('<!doctype html><title>x</title>' . $html, LIBXML_NOERROR);
        };
        $this->text = static fn(Dom\HTMLDocument $page, string $ids): array => array_map(
            static fn(string $id): string => trim((string) $page->getElementById($id)?->textContent),
            array_filter(explode(' ', $ids)),
        );
    });

    it('shows a client nothing', function () {
        $GLOBALS['wp_site']['can'] = ['edit_theme_options'];

        expect(($this->open)()->body->textContent)->toBe('');
    });

    it('gives every field the text that explains it, and each picture\'s buttons a name of their own', function () {
        $page = ($this->open)();
        foreach (['brand' => 'Empty keeps the YOOtheme name.', 'help_url' => 'https only. Empty keeps the YOOtheme help link.', 'theme_uri' => 'https only.'] as $field => $help) {
            expect(($this->text)($page, (string) $page->getElementById("whitelabel-{$field}")->getAttribute('aria-describedby')))->toBe([$help]);
        }
        foreach (['logo' => 'Logo', 'icon' => 'Admin icon', 'theme_screenshot' => 'Screenshot'] as $field => $label) {
            $choose = $page->getElementById("whitelabel-{$field}-choose");
            $remove = $page->getElementById("whitelabel-{$field}-remove");
            expect(($this->text)($page, (string) $choose->getAttribute('aria-labelledby')))->toBe(['Choose image', $label])
                ->and(($this->text)($page, (string) $remove->getAttribute('aria-labelledby')))->toBe(['Remove', $label])
                ->and(($this->text)($page, (string) $choose->getAttribute('aria-describedby')))->toHaveCount(1)
                ->and($remove->hasAttribute('hidden'))->toBeTrue();
        }
        foreach ($page->querySelectorAll('label[for]') as $label) {
            expect($page->getElementById((string) $label->getAttribute('for'))?->getAttribute('type'))->not->toBeNull()->not->toBe('hidden');
        }
        expect($page->querySelectorAll('.description:not([id])')->length)->toBe(0)->and($page->querySelectorAll('[aria-invalid]')->length)->toBe(0);
    });

    it('names a chosen picture, and escapes its name', function () {
        $GLOBALS['wp_site']['options']['whitelabel'] = ['logo' => '7'];
        $GLOBALS['wp_site']['titles'] = [7 => 'Acme "logo" <b>'];
        $page = ($this->open)();

        expect($page->querySelector('.whitelabel-media img')->getAttribute('alt'))->toBe('Acme "logo" <b>')
            ->and($page->getElementById('whitelabel-logo-remove')->hasAttribute('hidden'))->toBeFalse()
            ->and($page->querySelectorAll('.whitelabel-media img')[1]->getAttribute('alt'))->toBe('');
    });

    it('says which values were refused as the form names them, marks the fields, and forgets it', function () {
        $GLOBALS['wp_site']['transients'] = ['whitelabel_error_42' => ['help_url', 'icon']];
        $page = ($this->open)(['whitelabel' => 'invalid']);

        expect($page->querySelector('.notice-error')->textContent)->toBe('Some values were invalid and were not saved: Help URL, Admin icon.')
            ->and(array_map(static fn(Dom\Element $field): string => $field->id, iterator_to_array($page->querySelectorAll('[aria-invalid="true"]'))))->toBe(['whitelabel-help_url'])
            ->and($GLOBALS['wp_site']['transients'])->toBe([]);
    });

    it('says what the server locked', function () {
        $GLOBALS['wp_site']['constants'] = ['WHITELABEL_NAME' => 'Acme', 'WHITELABEL_LOGO' => 7, 'WHITELABEL_HIDE_HELP' => true];
        $page = ($this->open)();
        $locked = static fn(string $id): array => [$page->getElementById($id)->hasAttribute('disabled'), (string) $page->getElementById($id)->getAttribute('aria-describedby')];

        expect($locked('whitelabel-brand'))->toBe([true, 'whitelabel-brand-help whitelabel-brand-locked'])
            ->and($locked('whitelabel-logo-choose'))->toBe([true, 'whitelabel-logo-help whitelabel-logo-locked'])
            ->and($locked('whitelabel-logo-remove')[0])->toBeTrue()
            ->and($locked('whitelabel-logo')[0])->toBeTrue()
            ->and($locked('whitelabel-hide_help'))->toBe([true, 'whitelabel-hide_help-locked'])
            ->and($locked('whitelabel-help_url'))->toBe([false, 'whitelabel-help_url-help'])
            ->and($page->getElementById('whitelabel-brand-locked')->textContent)->toBe('Locked in wp-config.php.');
    });
});
