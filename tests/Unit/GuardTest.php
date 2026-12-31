<?php

declare(strict_types=1);

use WhiteLabel\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'whitelabel');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toStartWith('GuardTest.php:');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes the line another program can read: the plugin first, no more than 300 bytes of the message', function () {
    Guard::run('page', fn() => throw new RuntimeException('/a/ü ' . str_repeat('x', 400)));
    $line = (string) file_get_contents($this->log);
    $line = substr($line, (int) strpos($line, '] ') + 2);

    expect($line)->toStartWith('whitelabel {"event":"failed","level":"error","where":"page","error":"RuntimeException","message":"/a/\u00fc xxx')
        ->and(strlen(json_decode(substr($line, 11), true)['message']))->toBe(300)
        ->and(json_decode(substr($line, 11), true)['at'])->toBe('GuardTest.php:' . (__LINE__ - 6));
});
