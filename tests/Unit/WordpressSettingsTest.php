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
