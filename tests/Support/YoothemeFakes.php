<?php

declare(strict_types=1);

// The part of YOOtheme that the plugin talks to, written by hand after its public API. app() gives out what a test puts into
// $GLOBALS['yootheme_test'], by class name.

namespace YOOtheme {
    class Config
    {
        /** @param array<string, mixed> $values by their dotted path, as the plugin asks for them */
        public function __construct(public array $values = []) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function set(string $key, mixed $value): static
        {
            $this->values[$key] = $value;

            return $this;
        }

        public function del(string $key): static
        {
            unset($this->values[$key]);

            return $this;
        }
    }

    abstract class Storage
    {
        /** @var list<string> every key that was written */
        public array $written = [];

        /** @param array<string, mixed> $values */
        public function __construct(public array $values = []) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function set(string $key, mixed $value): static
        {
            $this->written[] = $key;
            $this->values[$key] = $value;

            return $this;
        }
    }

    class Translator
    {
        /** @var list<mixed> */
        public array $resources = [];

        /** @param array<string, string> $translations */
        public function __construct(private readonly array $translations = []) {}

        /** @param array<string, string> $parameters */
        public function trans(string $id, array $parameters = [], ?string $locale = null): string
        {
            return $this->translations[$id] ?? $id;
        }

        public function addResource(mixed $resource, ?string $locale = null): static
        {
            $this->resources[] = $resource;

            return $this;
        }
    }

    class Metadata
    {
        /** @var array<string, mixed> */
        public array $set = [];

        public function set(string $name, mixed $value): void
        {
            $this->set[$name] = $value;
        }
    }

    class Application
    {
        public static ?\Throwable $fault = null;

        /** @var list<string> */
        public static array $loaded = [];

        public static function getInstance(): static
        {
            return new static();
        }

        public function load(string $path): static
        {
            self::$loaded[] = $path;

            return self::$fault === null ? $this : throw self::$fault;
        }
    }

    class Event
    {
        /** @var list<array{string, callable, int}> */
        public static array $listeners = [];

        public static function on(string $event, callable $listener, int $priority = 0): void
        {
            self::$listeners[] = [$event, $listener, $priority];
        }
    }

    function app(string $id): object
    {
        return $GLOBALS['yootheme_test'][$id] ?? throw new \LogicException("{$id} is not registered");
    }
}

namespace YOOtheme\Http {
    class Exception extends \Exception
    {
        public function __construct(int $code, string $message = '')
        {
            parent::__construct($message, $code);
        }
    }
}

namespace WhiteLabel\Tests\Support {
    /** YOOtheme's own storage writes to the database of the CMS. */
    final class MemoryStorage extends \YOOtheme\Storage {}
}
