<?php

declare(strict_types=1);

namespace WhiteLabel\Tests\Support;

use WhiteLabel\Platform;
use WhiteLabel\Settings;

/** A CMS that answers what a test says, or fails like a database that is gone. */
final class FakePlatform implements Platform
{
    /** @param array<string, mixed> $stored */
    public function __construct(
        private readonly Settings $settings = new Settings(),
        private readonly bool|\Throwable $client = true,
        private readonly array|\Throwable $stored = [],
        private readonly string|\Throwable $image = '',
        private readonly string $cache = '/nowhere',
        private readonly string|\Throwable $locale = 'en_US',
    ) {}

    public function settings(): Settings
    {
        return $this->settings;
    }

    public function isClient(): bool
    {
        return $this->client instanceof \Throwable ? throw $this->client : $this->client;
    }

    public function storedThemeConfig(): array
    {
        return $this->stored instanceof \Throwable ? throw $this->stored : $this->stored;
    }

    public function imageUrl(string $ref): string
    {
        return $this->image instanceof \Throwable ? throw $this->image : $this->image;
    }

    public function locale(): string
    {
        return $this->locale instanceof \Throwable ? throw $this->locale : $this->locale;
    }

    public function cacheDir(): string
    {
        return $this->cache;
    }
}
