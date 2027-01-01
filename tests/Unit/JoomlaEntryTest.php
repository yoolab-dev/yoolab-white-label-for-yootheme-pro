<?php

declare(strict_types=1);

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\DI\Container;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\System\WhiteLabel\Extension\WhiteLabel;
use WhiteLabel\IconAssets;
use WhiteLabel\Tests\Support\ErrorLog;
use WhiteLabel\Tests\Support\JoomlaSite;
use YOOtheme\Application;
use YOOtheme\Config;
use YOOtheme\Event;
use YOOtheme\Http\Exception;

require_once dirname(__DIR__) . '/Support/JoomlaFakes.php';
require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';
require_once dirname(__DIR__, 2) . '/build/joomla/src/Extension/WhiteLabel.php';

/** A table as Joomla hands it to its plugins: the row's columns, and a place for the reason of a refusal. */
final class JoomlaTable extends stdClass
{
    /** @var list<string> */
    public array $errors = [];

    /** @param array<string, mixed> $columns */
    public function __construct(array $columns)
    {
        foreach ($columns as $name => $value) {
            $this->{$name} = $value;
        }
    }

    public function setError(string $message): void
    {
        $this->errors[] = $message;
    }
}

const OWN_OPTIONS = ['element' => 'whitelabel', 'folder' => 'system'];
const COULD_NOT_CHECK = 'White Label could not check this change, so nothing was saved. Please tell your agency.';

/** Saves outside YOOtheme's customizer, on Joomla: the doors a client could take around the save guard. */
beforeEach(function () {
    $this->log = new ErrorLog();
    $this->faults = [];
    $this->refusals = 0;
    $this->plugin = function (?object $application = null): WhiteLabel {
        $plugin = new WhiteLabel([], function (Throwable $e): void {
            $this->faults[] = $e->getMessage();
        }, function (BeforeSaveEvent $event): void {
            $this->refusals++;
            $event->addResult(false);
        });
        $application === null || $plugin->setApplication($application);

        return $plugin;
    };
    $this->save = function (string $context, object $table, bool $new = false): array {
        $event = new BeforeSaveEvent($context, $table, $new);
        ($this->plugin)()->onExtensionBeforeSave($event);

        return $event->results;
    };
});
afterEach(function () {
    $this->log->close();
    Application::$fault = null;
    Application::$loaded = [];
    Event::$listeners = [];
    unset($GLOBALS['yootheme_test']);
});

describe('the options of this plugin', function () {
    it('are changed by the agency only', function (?array $allowed, array $results) {
        JoomlaSite::open($allowed);
        $table = new JoomlaTable(OWN_OPTIONS);

        expect(($this->save)('com_plugins.plugin', $table))->toBe($results)
            ->and($table->errors)->toBe($results === [] ? [] : ['White Label: only the agency may change these settings.'])
            ->and($this->log->events())->toBe($results === [] ? [] : [['plugin' => 'whitelabel', 'level' => 'WARN', 'event' => 'settings_change_refused', 'user' => $allowed === null ? null : 42]]);
    })->with([
        'the agency' => [JoomlaSite::AGENCY, []],
        'a client' => [JoomlaSite::CLIENT, [false]],
        'someone who may edit plugins' => [['core.edit@com_plugins'], [false]],
        'nobody known' => [null, [false]],
    ]);

    it('are refused to a client on a Joomla whose tables carry no message any more', function () {
        JoomlaSite::open(JoomlaSite::CLIENT);

        expect(($this->save)('com_plugins.plugin', (object) OWN_OPTIONS))->toBe([false])->and($this->refusals)->toBe(0);
    });

    it('are no reason to touch other plugins or other forms', function (string $context, array $columns) {
        JoomlaSite::open(JoomlaSite::CLIENT);

        expect(($this->save)($context, new JoomlaTable($columns)))->toBe([]);
    })->with([
        'another plugin' => ['com_plugins.plugin', ['element' => 'cache', 'folder' => 'system']],
        'the same name elsewhere' => ['com_plugins.plugin', ['element' => 'whitelabel', 'folder' => 'content']],
        'no plugin at all' => ['com_plugins.plugin', []],
        'another form' => ['com_modules.module', OWN_OPTIONS],
    ]);
});

describe('a template style', function () {
    beforeEach(function () {
        $this->style = fn(array $config = ['webp' => true, 'logo' => 'b'], array $columns = []): JoomlaTable => new JoomlaTable($columns + ['id' => 9, 'template' => 'yootheme', 'params' => (string) json_encode(['config' => json_encode($config)])]);
        $this->open = function (array $allowed, array $options = []): object {
            JoomlaSite::open($allowed, $options);

            return JoomlaSite::database(fn(string $query): string => (string) json_encode(str_contains($query, 'custom_data') ? ['whitelabel_protected_keys' => ['edge_images']] : ['config' => '{"webp":false,"edge_images":"on","logo":"a"}']));
        };
        $this->config = static fn(JoomlaTable $table): mixed => json_decode(json_decode($table->params, true)['config'], true);
    });

    it('keeps the protected keys when a client saves it', function () {
        $database = ($this->open)(JoomlaSite::CLIENT);
        $table = ($this->style)();

        expect(($this->save)('com_templates.style', $table))->toBe([])
            ->and(($this->config)($table))->toEqual(['webp' => false, 'edge_images' => 'on', 'logo' => 'b'])
            ->and($database->run[1])->toContain('id = {9}')
            ->and($this->log->events())->toBe([['plugin' => 'whitelabel', 'level' => 'WARN', 'event' => 'protected_keys_reset', 'keys' => ['webp'], 'via' => 'com_templates']]);
    });

    it('compares a new style with the site\'s own', function () {
        $database = ($this->open)(JoomlaSite::CLIENT);
        ($this->save)('com_templates.style', $table = ($this->style)(), true);

        expect(($this->config)($table))->toEqual(['webp' => false, 'edge_images' => 'on', 'logo' => 'b'])->and($database->run[1])->toContain("template = 'yootheme'");
    });

    it('says nothing when a client changed no protected key', function () {
        ($this->open)(JoomlaSite::CLIENT);
        ($this->save)('com_templates.style', $table = ($this->style)(['webp' => false, 'edge_images' => 'on', 'logo' => 'b']));

        expect(($this->config)($table))->toEqual(['webp' => false, 'edge_images' => 'on', 'logo' => 'b'])->and($this->log->events())->toBe([]);
    });

    it('is left as it is for everybody else', function (array $allowed, array $options, string $template) {
        $database = ($this->open)($allowed, $options);
        $table = ($this->style)(columns: ['template' => $template]);
        $before = $table->params;

        expect(($this->save)('com_templates.style', $table))->toBe([])->and($table->params)->toBe($before)->and($database->run)->toBe([]);
    })->with([
        'the agency' => [JoomlaSite::AGENCY, [], 'yootheme'],
        'nothing hidden' => [JoomlaSite::CLIENT, ['hide_technical' => '0'], 'yootheme'],
        'another template' => [JoomlaSite::CLIENT, [], 'cassiopeia'],
    ]);

    it('is left as it is when neither side has settings', function () {
        JoomlaSite::open(JoomlaSite::CLIENT);
        JoomlaSite::database(fn(): string => '');
        $table = new JoomlaTable(['id' => 9, 'template' => 'yootheme', 'params' => '{"x":1}']);

        expect(($this->save)('com_templates.style', $table))->toBe([])->and($table->params)->toBe('{"x":1}');
    });

    it('is refused when it cannot be checked', function (string $fault) {
        ($this->open)(JoomlaSite::CLIENT);
        $table = ($this->style)();
        if ($fault === 'no database') {
            Factory::$container = new Container();
        } else {
            $table = new class {
                public int $id = 9;
                public string $template = 'yootheme';
                public string $params = '{}';
            };
        }

        expect(($this->save)('com_templates.style', $table))->toBe([false])->and($this->refusals)->toBe(1)
            ->and($this->log->events()[0])->toMatchArray(['event' => 'failed', 'where' => 'save guard']);
    })->with(['no database', 'not a table']);
});

describe('the plugin in the administrator', function () {
    it('starts with YOOtheme, and locks when that fails', function () {
        ($this->plugin)()->onAfterInitialise();
        expect(Application::$loaded)->toBe([dirname(__DIR__, 2) . '/build/joomla/modules/*/bootstrap.php'])->and($this->faults)->toBe([]);

        Application::$fault = new RuntimeException('Missing file');
        ($this->plugin)()->onAfterInitialise();
        expect($this->faults)->toBe(['Missing file']);
    });

    it('names itself after the brand there only', function (string $client, array $options, int $files) {
        $language = new Language();
        $application = JoomlaSite::open(JoomlaSite::CLIENT, $options, $client, $language);
        try {
            ($this->plugin)($application)->onAfterInitialise();
            expect($language->loaded)->toHaveCount($files)->and($this->log->events())->toBe([]);
        } finally {
            foreach (['/cache/whitelabel/language/en-GB', '/cache/whitelabel/language', '/cache/whitelabel', '/cache', ''] as $dir) {
                array_map('unlink', glob(JPATH_ROOT . $dir . '/*.ini') ?: []);
                is_dir(JPATH_ROOT . $dir) && rmdir(JPATH_ROOT . $dir);
            }
        }
    })->with([
        'administrator' => ['administrator', ['brand' => 'Acme'], 1],
        'the website' => ['site', ['brand' => 'Acme'], 0],
        'no brand' => ['administrator', [], 0],
    ]);

    it('starts without a language: Joomla has none yet when a request fails early', function () {
        ($this->plugin)(JoomlaSite::open(JoomlaSite::CLIENT, ['brand' => 'Acme']))->onAfterInitialise();

        expect($this->log->events())->toBe([]);
    });

    it('shows the agency\'s icon there only', function (string $client, string $icon, bool $shown) {
        mkdir(JPATH_ROOT . '/images', 0o777, true);
        file_put_contents(JPATH_ROOT . '/images/icon.svg', 'x');
        $document = new HtmlDocument();
        try {
            ($this->plugin)(JoomlaSite::open(JoomlaSite::CLIENT, ['icon' => $icon], $client, null, $document))->onBeforeCompileHead();
        } finally {
            unlink(JPATH_ROOT . '/images/icon.svg');
            rmdir(JPATH_ROOT . '/images');
            rmdir(JPATH_ROOT);
        }

        expect($document->styles)->toBe($shown ? [IconAssets::joomla('/joomla/images/icon.svg')] : []);
    })->with([
        'administrator' => ['administrator', 'images/icon.svg', true],
        'the website' => ['site', 'images/icon.svg', false],
        'no icon' => ['administrator', '', false],
        'a file that is gone' => ['administrator', 'images/gone.svg', false],
    ]);
});

/** services/provider.php when the plugin's own files are damaged: here they are, there is no modules/ folder beside it. */
describe('a damaged installation', function () {
    beforeEach(function () {
        $this->start = function (?array $allowed, array $options = []): PluginInterface {
            JoomlaSite::open($allowed, $options);
            $this->dispatcher = new class implements DispatcherInterface {
                /** @var list<array{string, callable, int}> */
                public array $listeners = [];

                public function addListener(string $event, callable $listener, int $priority = 0): bool
                {
                    $this->listeners[] = [$event, $listener, $priority];

                    return true;
                }
            };
            $container = Factory::getContainer();
            $container->set(DispatcherInterface::class, $this->dispatcher);
            (require dirname(__DIR__, 2) . '/build/joomla/services/provider.php')->register($container);

            return $container->get(PluginInterface::class);
        };
    });

    it('takes saves in the customizer and the API key from clients, never from the agency', function (?array $allowed, array $options, bool $locked) {
        $plugin = ($this->start)($allowed, $options);
        $plugin->onAfterInitialise();
        [[$event, $save, $priority]] = Event::$listeners;
        [[$head, $hide, $before]] = $this->dispatcher->listeners;
        $GLOBALS['yootheme_test'][Config::class] = $config = new Config(['customizer.config.yootheme_apikey' => 'SECRET']);
        $hide();

        expect([$event, $priority, $head, $before])->toBe(['config.save', 10, 'onBeforeCompileHead', 10])
            ->and($config->values)->toBe($locked ? [] : ['customizer.config.yootheme_apikey' => 'SECRET'])
            ->and($this->log->events()[0])->toMatchArray(['event' => 'failed', 'where' => 'boot', 'message' => 'Missing file: autoload.php']);
        $locked
            ? expect(fn() => $save(['webp' => true]))->toThrow(fn(Exception $e) => expect([$e->getCode(), $e->getMessage()])->toBe([503, COULD_NOT_CHECK]))
            : expect($save(['webp' => true]))->toBe(['webp' => true]);
    })->with([
        'a client' => [JoomlaSite::CLIENT, [], true],
        'nobody known' => [null, [], true],
        'the agency' => [JoomlaSite::AGENCY, [], false],
        'nothing hidden' => [JoomlaSite::CLIENT, ['hide_technical' => '0'], false],
        'a permission of the agency\'s own' => [['agency.manage@'], ['agency_capability' => 'agency.manage'], false],
        'a permission that is none' => [JoomlaSite::AGENCY, ['agency_capability' => ['core.admin']], true],
    ]);

    it('refuses the other two doors too', function (?array $allowed, string $context, object $table, array $results) {
        $event = new BeforeSaveEvent($context, $table);
        ($this->start)($allowed)->onExtensionBeforeSave($event);

        expect($event->results)->toBe($results);
        if ($table instanceof JoomlaTable) {
            expect($table->errors)->toBe($results === [] ? [] : [COULD_NOT_CHECK]);
        }
    })->with([
        'own options, a client' => [JoomlaSite::CLIENT, 'com_plugins.plugin', fn() => new JoomlaTable(OWN_OPTIONS), [false]],
        'own options, the agency' => [JoomlaSite::AGENCY, 'com_plugins.plugin', fn() => new JoomlaTable(OWN_OPTIONS), []],
        'another plugin' => [JoomlaSite::CLIENT, 'com_plugins.plugin', fn() => new JoomlaTable(['element' => 'cache', 'folder' => 'system']), []],
        'the style, a client' => [JoomlaSite::CLIENT, 'com_templates.style', fn() => new JoomlaTable(['template' => 'yootheme']), [false]],
        'the style, a table without messages' => [JoomlaSite::CLIENT, 'com_templates.style', fn() => (object) ['template' => 'yootheme'], [false]],
        'the style, the agency' => [JoomlaSite::AGENCY, 'com_templates.style', fn() => new JoomlaTable(['template' => 'yootheme']), []],
        'another template' => [JoomlaSite::CLIENT, 'com_templates.style', fn() => new JoomlaTable(['template' => 'cassiopeia']), []],
        'another form' => [JoomlaSite::CLIENT, 'com_modules.module', fn() => new JoomlaTable(OWN_OPTIONS), []],
    ]);

    it('refuses in the language of the client', function (string $tag, string $message) {
        $plugin = ($this->start)(JoomlaSite::CLIENT);
        JoomlaSite::open(JoomlaSite::CLIENT, language: new Language($tag));
        $plugin->onExtensionBeforeSave(new BeforeSaveEvent('com_plugins.plugin', $table = new JoomlaTable(OWN_OPTIONS)));

        expect($table->errors)->toBe([$message]);
    })->with([
        ['pt-BR', 'O White Label não conseguiu verificar esta alteração, por isso nada foi salvo. Avise sua agência.'],
        ['es-ES', 'White Label no ha podido comprobar este cambio, por lo que no se ha guardado nada. Avise a su agencia.'],
        ['de-DE', 'White Label konnte diese Änderung nicht prüfen, deshalb wurde nichts gespeichert. Bitte informieren Sie Ihre Agentur.'],
        ['fr-FR', COULD_NOT_CHECK],
    ]);

    it('says so when Joomla has no dispatcher', function () {
        $container = new Container();
        $container->set(DispatcherInterface::class, new stdClass());
        (require dirname(__DIR__, 2) . '/build/joomla/services/provider.php')->register($container);

        expect(fn() => $container->get(PluginInterface::class))->toThrow(UnexpectedValueException::class, 'Joomla has no event dispatcher');
    });
});
