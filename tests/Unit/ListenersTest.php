<?php

declare(strict_types=1);

use WhiteLabel\Listener\ApiKeyListener;
use WhiteLabel\Listener\CustomizerListener;
use WhiteLabel\Listener\SaveListener;
use WhiteLabel\LogoAssets;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Settings;
use WhiteLabel\Tests\Support\ErrorLog;
use WhiteLabel\Tests\Support\FakePlatform;
use WhiteLabel\Tests\Support\MemoryStorage;
use YOOtheme\Config;
use YOOtheme\Http\Exception;
use YOOtheme\Metadata;
use YOOtheme\Storage;
use YOOtheme\Translator;

require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';

const API_KEY = 'customizer.config.yootheme_apikey';

/** Who sees and who may change what: a fault must never give a client more than the agency released. */
beforeEach(function () {
    $this->log = new ErrorLog();
    $this->gone = new RuntimeException('database is gone');
});
afterEach(fn() => $this->log->close());

describe('the API key in the page', function () {
    it('goes out to the agency only', function (Settings $settings, bool $client, bool $stays) {
        $config = new Config([API_KEY => 'SECRET', 'other' => 1]);
        (new ApiKeyListener($config, new FakePlatform($settings, $client)))->handle();

        expect($config->values)->toBe($stays ? [API_KEY => 'SECRET', 'other' => 1] : ['other' => 1])
            ->and($this->log->events())->toBe([]);
    })->with([
        'a client' => [new Settings(), true, false],
        'the agency' => [new Settings(), false, true],
        'a client who may see the technical panels' => [new Settings(hideTechnical: false), true, true],
    ]);

    it('stays out when nobody knows who is looking', function () {
        $config = new Config([API_KEY => 'SECRET']);
        (new ApiKeyListener($config, new FakePlatform(client: $this->gone)))->handle();

        expect($config->values)->toBe([])
            ->and($this->log->events()[0])->toMatchArray(['event' => 'failed', 'where' => 'api key', 'message' => 'database is gone']);
    });

    it('asks nothing on a page without the key', function () {
        (new ApiKeyListener(new Config(), new FakePlatform(client: $this->gone)))->handle();

        expect($this->log->events())->toBe([]);
    });
});

describe('a save in the customizer', function () {
    beforeEach(function () {
        $this->stored = ['version' => '5.0.60', 'webp' => false, 'yootheme_apikey' => 'STORED', 'edge_images' => 'on', 'logo' => 'a'];
        $this->posted = ['version' => '5.0.60', 'webp' => true, 'yootheme_apikey' => 'ATTACK', 'edge_images' => 'off', 'logo' => 'b'];
        $this->storage = new MemoryStorage([ProtectedKeyStore::STORAGE_KEY => ['edge_images']]);
    });

    it('keeps the protected keys of a client, and says which ones it put back', function () {
        $saved = (new SaveListener(new FakePlatform(stored: $this->stored), $this->storage))->handle($this->posted);

        expect($saved)->toEqual(['logo' => 'b'] + $this->stored)
            ->and($this->log->events())->toBe([['plugin' => 'whitelabel', 'level' => 'WARN', 'event' => 'protected_keys_reset', 'keys' => ['edge_images', 'webp', 'yootheme_apikey']]]);
    });

    it('says nothing when a client changed no protected key', function () {
        $saved = (new SaveListener(new FakePlatform(stored: $this->stored), $this->storage))->handle(['logo' => 'b'] + $this->stored);

        expect($saved)->toEqual(['logo' => 'b'] + $this->stored)->and($this->log->events())->toBe([]);
    });

    it('lets everything through for the agency, and for clients when nothing is hidden', function (Settings $settings, bool $client) {
        expect((new SaveListener(new FakePlatform($settings, $client, $this->stored), $this->storage))->handle($this->posted))->toBe($this->posted);
    })->with(['the agency' => [new Settings(), false], 'nothing hidden' => [new Settings(hideTechnical: false), true]]);

    it('refuses a client whose page is older than the stored settings', function () {
        $save = fn() => (new SaveListener(new FakePlatform(stored: $this->stored), $this->storage))->handle(['version' => '5.0.59'] + $this->posted);

        expect($save)->toThrow(function (Exception $e) {
            expect([$e->getCode(), $e->getMessage()])->toBe([409, SaveListener::OUTDATED]);
        })->and($this->log->events())->toBe([]);
    });

    it('refuses the save when it cannot be checked, and logs why', function (string $broken) {
        $platform = $broken === 'user' ? new FakePlatform(client: $this->gone, stored: $this->gone) : new FakePlatform(stored: $this->gone);

        expect(fn() => (new SaveListener($platform, $this->storage))->handle($this->posted))->toThrow(function (Exception $e) {
            expect([$e->getCode(), $e->getMessage()])->toBe([503, SaveListener::REFUSED]);
        })->and(array_column($this->log->events(), 'message'))->toBe(array_fill(0, $broken === 'user' ? 2 : 1, 'database is gone'))
            ->and(array_unique(array_column($this->log->events(), 'where')))->toBe(['save guard']);
    })->with(['user', 'stored settings']);
});

describe('the customizer', function () {
    beforeEach(function () {
        $this->customizer = [
            'panels' => ['css' => ['title' => 'CSS', 'help' => [1]], 'advanced' => ['fields' => ['webp' => ['type' => 'checkbox'], 'edge_images' => ['type' => 'select']]]],
            'sections' => ['settings' => ['fields' => ['settings' => ['items' => ['css' => 'CSS', 'advanced' => 'Advanced']]]]],
        ];
        $this->storage = new MemoryStorage();
        $this->metadata = new Metadata();
        $this->translator = new Translator(['YOOtheme Help' => 'YOOtheme Hilfe']);
        $this->config = new Config(['customizer' => $this->customizer]);
        $this->handle = function (FakePlatform $platform): void {
            (new CustomizerListener($this->config, $this->translator, $this->metadata, $platform, $this->storage))->handle();
        };
        $this->dir = sys_get_temp_dir() . '/whitelabel-listeners-' . bin2hex(random_bytes(4));
    });
    afterEach(function () {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        is_dir($this->dir) && rmdir($this->dir);
    });

    it('hides the technical panels and the help from a client, and remembers the keys they own', function () {
        ($this->handle)(new FakePlatform());

        expect($this->config->values['customizer'])->toBe([
            'panels' => ['css' => ['title' => 'CSS']],
            'sections' => ['settings' => ['fields' => ['settings' => ['items' => ['css' => 'CSS']]]]],
        ])->and($this->storage->values)->toBe([ProtectedKeyStore::STORAGE_KEY => ['edge_images', 'webp']]);
    });

    it('hides only what the agency chose', function (Settings $settings, array $panels, array $written) {
        ($this->handle)(new FakePlatform($settings));

        expect(array_map(array_keys(...), $this->config->values['customizer']['panels']))->toBe($panels)
            ->and($this->storage->written)->toBe($written);
    })->with([
        'the panels' => [new Settings(hideHelp: false), ['css' => ['title', 'help']], [ProtectedKeyStore::STORAGE_KEY]],
        'the help' => [new Settings(hideTechnical: false), ['css' => ['title'], 'advanced' => ['fields']], []],
        'nothing' => [new Settings(hideTechnical: false, hideHelp: false), ['css' => ['title', 'help'], 'advanced' => ['fields']], []],
    ]);

    it('shows the agency everything, and remembers the keys for the clients', function () {
        ($this->handle)(new FakePlatform(client: false));

        expect($this->config->values)->toBe(['customizer' => $this->customizer])
            ->and($this->storage->values)->toBe([ProtectedKeyStore::STORAGE_KEY => ['edge_images', 'webp']]);
    });

    it('writes the keys only when they changed', function () {
        $this->storage->values = [ProtectedKeyStore::STORAGE_KEY => ['edge_images', 'webp']];
        ($this->handle)(new FakePlatform());

        expect($this->storage->written)->toBe([]);
    });

    it('does nothing with a customizer it cannot read', function () {
        $this->config->values['customizer'] = 'x';
        ($this->handle)(new FakePlatform());

        expect($this->config->values)->toBe(['customizer' => 'x'])->and($this->storage->written)->toBe([])
            ->and($this->metadata->set)->toBe([])->and($this->translator->resources)->toBe([])->and($this->log->events())->toBe([]);
    });

    it('shows the brand: name, help link, logo and texts', function () {
        ($this->handle)(new FakePlatform(new Settings('Acme', 'https://help.example/', logo: '7'), image: '/logo.png', cache: $this->dir));

        expect($this->config->values['customizer.name'])->toBe('Acme')
            ->and($this->config->values['customizer.help'])->toBe('https://help.example/')
            ->and($this->metadata->set)->toBe(['script:whitelabel-logo' => LogoAssets::script('Acme', '/logo.png')])
            ->and($this->translator->resources)->toHaveCount(1)
            ->and(json_decode((string) file_get_contents($this->translator->resources[0]), true))->toBe(['YOOtheme Help' => 'Acme Hilfe', 'YOOtheme' => 'Acme'])
            ->and($this->log->events())->toBe([]);
    });

    it('shows a logo without a name, and a name without a logo', function (Settings $settings, string $image, string $script) {
        ($this->handle)(new FakePlatform($settings, image: $image, cache: $this->dir));

        expect($this->metadata->set)->toBe(['script:whitelabel-logo' => $script])
            ->and(isset($this->config->values['customizer.name']))->toBe($settings->brand !== '')
            ->and($this->config->values)->not->toHaveKey('customizer.help');
    })->with([
        'a logo' => [new Settings(logo: '7'), '/logo.png', LogoAssets::script('', '/logo.png')],
        'a name' => [new Settings('Acme'), '/never-asked.png', LogoAssets::script('Acme')],
    ]);

    it('keeps the panels hidden when the brand fails', function () {
        ($this->handle)(new FakePlatform(new Settings(logo: '7'), image: $this->gone));

        expect($this->config->values['customizer']['panels'])->toBe(['css' => ['title' => 'CSS']])
            ->and(array_column($this->log->events(), 'where'))->toBe(['brand']);
    });

    it('keeps the panels hidden when another plugin adds a field without a name', function () {
        $this->config->values['customizer']['panels']['advanced']['fields'][] = ['type' => 'text', 'label' => 'x'];
        ($this->handle)(new FakePlatform());

        expect($this->config->values['customizer']['panels'])->toBe(['css' => ['title' => 'CSS']])
            ->and($this->storage->values)->toBe([ProtectedKeyStore::STORAGE_KEY => ['edge_images', 'webp']])->and($this->log->events())->toBe([]);
    });

    it('keeps the panels hidden when the keys cannot be stored', function () {
        $this->storage = new class extends Storage {
            public function set(string $key, mixed $value): static
            {
                throw new RuntimeException('database is read-only');
            }
        };
        ($this->handle)(new FakePlatform());

        expect($this->config->values['customizer']['panels'])->toBe(['css' => ['title' => 'CSS']])
            ->and(array_column($this->log->events(), 'where'))->toBe(['protected keys']);
    });

    it('goes on without the texts when their folder cannot be written', function () {
        set_error_handler(static fn(): bool => true, E_WARNING);
        try {
            ($this->handle)(new FakePlatform(new Settings('Acme'), cache: '/dev/null/whitelabel'));
        } finally {
            restore_error_handler();
        }

        expect($this->config->values['customizer.name'])->toBe('Acme')->and($this->translator->resources)->toBe([])
            ->and($this->log->events())->toBe([['plugin' => 'whitelabel', 'level' => 'WARN', 'event' => 'strings_unavailable', 'reason' => 'whitelabel: cannot create /dev/null/whitelabel']]);
    });
});
