<?php

declare(strict_types=1);

// Joomla as the tests need it, written by hand after its public API: what the plugin's entry files, its extension class and
// its installer script name, a user with a list of permissions, and a database that keeps the queries it gets.

namespace Joomla\CMS\Installer {
    defined('_JEXEC') || define('_JEXEC', 1);
    defined('JVERSION') || define('JVERSION', '4.4.14'); // a site the script refuses
    defined('JPATH_ROOT') || define('JPATH_ROOT', sys_get_temp_dir() . '/whitelabel-joomla-' . getmypid());

    class InstallerAdapter {}

    interface InstallerScriptInterface
    {
        public function install(InstallerAdapter $adapter): bool;

        public function update(InstallerAdapter $adapter): bool;

        public function uninstall(InstallerAdapter $adapter): bool;

        public function preflight(string $type, InstallerAdapter $adapter): bool;

        public function postflight(string $type, InstallerAdapter $adapter): bool;
    }
}

namespace Joomla\DI {
    interface ServiceProviderInterface
    {
        public function register(Container $container): void;
    }

    class Container
    {
        /** @var array<string, mixed> */
        public array $services = [];

        public function set(string $key, mixed $value): static
        {
            $this->services[$key] = $value;

            return $this;
        }

        public function get(string $key): mixed
        {
            $service = $this->services[$key] ?? throw new \OutOfBoundsException("{$key} is not registered");

            return $service instanceof \Closure ? $service($this) : $service;
        }
    }
}

namespace Joomla\Event {
    interface DispatcherInterface
    {
        public function addListener(string $event, callable $listener, int $priority = 0): bool;
    }

    interface SubscriberInterface
    {
        /** @return array<string, string|array{string, int}> */
        public static function getSubscribedEvents(): array;
    }

    final class Priority
    {
        public const NORMAL = 0;
    }
}

namespace Joomla\CMS\Extension {
    interface PluginInterface {}
}

namespace Joomla\CMS\Language {
    class Language
    {
        /** @var list<list<mixed>> */
        public array $loaded = [];

        /** @var array<string, string> what Joomla has read so far */
        private array $strings = [];

        public function __construct(private readonly string $tag = 'en-GB') {}

        public function getTag(): string
        {
            return $this->tag;
        }

        public function hasKey(string $key): bool
        {
            return isset($this->strings[$key]);
        }

        public function text(string $key): string
        {
            return $this->strings[$key] ?? $key;
        }

        /** Like Joomla: the file in English first, then in the language. */
        public function read(string $folder, string $file): void
        {
            foreach (['en-GB', $this->tag] as $tag) {
                if (is_file("{$folder}/language/{$tag}/{$file}")) {
                    $this->strings = array_replace($this->strings, str_replace('\\"', '"', parse_ini_file("{$folder}/language/{$tag}/{$file}", false, INI_SCANNER_RAW) ?: []));
                }
            }
        }

        public function load(string $extension, string $path, ?string $tag = null, bool $reload = false, bool $default = true): bool
        {
            $this->loaded[] = [$extension, $path, $tag, $reload, $default];
            $this->read($path, "{$extension}.ini");

            return true;
        }
    }

    final class Text
    {
        public static function _(string $key): string
        {
            return \Joomla\CMS\Factory::getApplication()->getLanguage()?->text($key) ?? $key;
        }
    }
}

namespace Joomla\CMS\Document {
    class HtmlDocument
    {
        /** @var list<string> */
        public array $styles = [];

        public function getWebAssetManager(): static
        {
            return $this;
        }

        public function addInlineStyle(string $css): static
        {
            $this->styles[] = $css;

            return $this;
        }
    }
}

namespace Joomla\CMS\Application {
    class CMSApplication
    {
        /** @var list<array{string, string}> */
        public array $messages = [];

        /** @param object|null $user null: Joomla does not know the visitor yet */
        public function __construct(
            private readonly ?object $user = null,
            private readonly string $client = 'administrator',
            private readonly ?\Joomla\CMS\Language\Language $language = null,
            private readonly ?object $document = null,
        ) {}

        public function enqueueMessage(string $message, string $type = 'message'): void
        {
            $this->messages[] = [$message, $type];
        }

        public function getIdentity(): ?object
        {
            return $this->user;
        }

        public function isClient(string $name): bool
        {
            return $name === $this->client;
        }

        public function getLanguage(): ?\Joomla\CMS\Language\Language
        {
            return $this->language;
        }

        public function getDocument(): ?object
        {
            return $this->document;
        }
    }
}

namespace Joomla\CMS\Plugin {
    abstract class CMSPlugin implements \Joomla\CMS\Extension\PluginInterface
    {
        private ?object $application = null;

        /** @param array<string, mixed> $config */
        public function __construct(public readonly array $config = []) {}

        public function setApplication(object $application): void
        {
            $this->application = $application;
        }

        protected function getApplication(): ?object
        {
            return $this->application;
        }
    }

    final class PluginHelper
    {
        /** The plugin's row, or null when it is switched off: Joomla answers with an empty list then. */
        public static ?object $plugin = null;

        public static function getPlugin(string $type, string $name): mixed
        {
            return [$type, $name] === ['system', 'whitelabel'] ? self::$plugin ?? [] : throw new \LogicException("{$type}/{$name} is not ours");
        }
    }
}

namespace Joomla\CMS\Uri {
    final class Uri
    {
        public static string $root = '/joomla';

        public static function root(bool $pathonly = false): string
        {
            return $pathonly ? self::$root : 'https://site.example' . self::$root . '/';
        }
    }
}

namespace Joomla\CMS\Event\Model {
    class BeforeSaveEvent
    {
        /** @var list<bool> */
        public array $results = [];

        public function __construct(private readonly string $context, private readonly object $item, private readonly bool $new = false) {}

        public function getContext(): string
        {
            return $this->context;
        }

        public function getItem(): object
        {
            return $this->item;
        }

        public function getIsNew(): bool
        {
            return $this->new;
        }

        public function addResult(bool $result): void
        {
            $this->results[] = $result;
        }
    }
}

namespace Joomla\Database {
    interface DatabaseInterface {}

    /** Builds the text as Joomla does; a bound value stands in it as {value}. */
    class DatabaseQuery
    {
        /** @var array<string, list<string>> */
        private array $parts = ['SELECT' => [], 'UPDATE' => [], 'SET' => [], 'FROM' => [], 'WHERE' => [], 'ORDER BY' => []];

        /** @var array<string, string> */
        private array $bound = [];

        public function __toString(): string
        {
            $text = [];
            foreach (array_filter($this->parts) as $name => $values) {
                $text[] = $name . ' ' . implode($name === 'WHERE' ? ' AND ' : ', ', $values);
            }

            return strtr(implode(' ', $text), $this->bound);
        }

        public function select(string $columns): static
        {
            return $this->add('SELECT', $columns);
        }

        public function update(string $table): static
        {
            return $this->add('UPDATE', $table);
        }

        public function set(string $change): static
        {
            return $this->add('SET', $change);
        }

        public function from(string $table): static
        {
            return $this->add('FROM', $table);
        }

        public function where(string $condition): static
        {
            return $this->add('WHERE', $condition);
        }

        public function order(string $columns): static
        {
            return $this->add('ORDER BY', $columns);
        }

        public function bind(string $key, mixed &$value): static
        {
            $this->bound[$key] = '{' . $value . '}';

            return $this;
        }

        private function add(string $part, string $text): static
        {
            $this->parts[$part][] = $text;

            return $this;
        }
    }

    class DatabaseDriver implements DatabaseInterface
    {
        /** @var list<string> every query that was run */
        public array $run = [];

        private string $query = '';

        /** @param \Closure(string): mixed $answer */
        public function __construct(private readonly \Closure $answer) {}

        public function createQuery(): DatabaseQuery
        {
            return new DatabaseQuery();
        }

        public function setQuery(mixed $query, int $offset = 0, int $limit = 0): static
        {
            $this->query = $query . ($limit > 0 ? " LIMIT {$offset}, {$limit}" : '');

            return $this;
        }

        public function loadResult(): mixed
        {
            $this->run[] = $this->query;

            return ($this->answer)($this->query);
        }

        public function execute(): bool
        {
            $this->run[] = $this->query;

            return true;
        }
    }
}

namespace Joomla\Filesystem {
    final class Folder
    {
        /** @var list<string> */
        public static array $deleted = [];

        public static function delete(string $path): bool
        {
            self::$deleted[] = $path;

            return true;
        }
    }
}

namespace Joomla\CMS {
    use Joomla\CMS\Application\CMSApplication;
    use Joomla\DI\Container;

    class Factory
    {
        public static ?CMSApplication $application = null;

        public static ?Container $container = null;

        public static function getApplication(): CMSApplication
        {
            return self::$application ??= new CMSApplication();
        }

        public static function getContainer(): Container
        {
            return self::$container ??= new Container();
        }
    }
}

namespace WhiteLabel\Joomla {
    /** The server's locks are constants, and a constant stays for the whole run: a test sets them up here instead. */
    function defined(string $name): bool
    {
        return isset($GLOBALS['joomla_constants'][$name]);
    }

    function constant(string $name): mixed
    {
        return $GLOBALS['joomla_constants'][$name];
    }
}

namespace WhiteLabel\Tests\Support {
    use Joomla\CMS\Application\CMSApplication;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Language\Language;
    use Joomla\CMS\Plugin\PluginHelper;
    use Joomla\Database\DatabaseDriver;
    use Joomla\Database\DatabaseInterface;
    use Joomla\DI\Container;

    final class JoomlaSite
    {
        /** What a client of the agency may do; a super user may do anything. */
        public const array CLIENT = ['core.edit@com_templates'];

        public const array AGENCY = ['core.edit@com_templates', 'core.admin@'];

        /**
         * A site with one signed-in user and this plugin's options.
         *
         * @param list<string>|null $allowed "action@asset" for all the user may do; null: nobody is known
         * @param array<string, mixed>|null $options null: the plugin's row is not there
         */
        public static function open(?array $allowed, ?array $options = [], string $client = 'administrator', ?Language $language = null, ?object $document = null): CMSApplication
        {
            PluginHelper::$plugin = $options === null ? null : (object) ['type' => 'system', 'name' => 'whitelabel', 'params' => (string) json_encode($options)];
            Factory::$container = new Container();

            return Factory::$application = new CMSApplication($allowed === null ? null : new class ($allowed) {
                public int $id = 42;

                /** @param list<string> $allowed */
                public function __construct(private readonly array $allowed) {}

                public function authorise(string $action, ?string $asset = null): bool
                {
                    return in_array($action . '@' . $asset, $this->allowed, true);
                }
            }, $client, $language, $document);
        }

        /** @param \Closure(string): mixed $answer */
        public static function database(\Closure $answer): DatabaseDriver
        {
            $database = new DatabaseDriver($answer);
            Factory::getContainer()->set(DatabaseInterface::class, $database);

            return $database;
        }
    }
}
