<?php

declare(strict_types=1);

namespace WhiteLabel\Tests\Support;

/** Sends PHP's error log to a temporary file while a test runs, and reads the plugin's events back. */
final class ErrorLog
{
    private readonly string $file;

    private readonly string $before;

    public function __construct()
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'whitelabel-log');
        $this->before = (string) ini_set('error_log', $this->file);
    }

    /** @return list<array<string, mixed>> the JSON object of every line */
    public function events(): array
    {
        $lines = array_filter(explode("\n", (string) file_get_contents($this->file)));

        return array_values(array_map(static fn(string $line): array => (array) json_decode(substr($line, (int) strpos($line, '{')), true), $lines));
    }

    public function close(): void
    {
        ini_set('error_log', $this->before);
        unlink($this->file);
    }
}
