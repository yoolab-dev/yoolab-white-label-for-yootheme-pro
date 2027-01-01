<?php

declare(strict_types=1);

use WhiteLabel\AtomicFile;

/** Generated files: written whole or not at all, and never left half done beside the real one. */
beforeEach(function () {
    $this->dir = sys_get_temp_dir() . '/whitelabel-file-' . bin2hex(random_bytes(4));
});
afterEach(function () {
    foreach (['/a/b/file.json', '/a/b', '/a', '/file', ''] as $path) {
        is_dir($this->dir . $path) && !is_link($this->dir . $path) ? rmdir($this->dir . $path) : @unlink($this->dir . $path);
    }
});

it('creates the folders, readable by the web server and writable by the owner only', function () {
    $umask = umask(0);
    try {
        AtomicFile::replace($this->dir . '/a/b/file.json', 'one');
    } finally {
        umask($umask);
    }

    expect(file_get_contents($this->dir . '/a/b/file.json'))->toBe('one')
        ->and(fileperms($this->dir . '/a/b') & 0o777)->toBe(0o755)
        ->and(scandir($this->dir . '/a/b'))->toBe(['.', '..', 'file.json']);
});

it('writes into a folder that is there', function () {
    mkdir($this->dir);
    AtomicFile::replace($this->dir . '/file', 'one');
    AtomicFile::replace($this->dir . '/file', '');

    expect(file_get_contents($this->dir . '/file'))->toBe('');
});

it('writes its temporary file beside the real one, whatever folder PHP runs in', function () {
    $folder = (string) getcwd();
    chdir('/'); // nothing can be written there
    try {
        AtomicFile::replace($this->dir . '/file', 'one');
    } finally {
        chdir($folder);
    }

    expect(file_get_contents($this->dir . '/file'))->toBe('one');
});

it('writes a file once', function () {
    AtomicFile::writeOnce($this->dir . '/file', 'one');
    AtomicFile::writeOnce($this->dir . '/file', 'two');

    expect(file_get_contents($this->dir . '/file'))->toBe('one');
});

it('says so when the folder cannot be created', function () {
    file_put_contents($this->dir, 'a file in the way');

    expect(fn() => @AtomicFile::replace($this->dir . '/a/file', 'x'))->toThrow(RuntimeException::class, "whitelabel: cannot create {$this->dir}/a");
});

it('says so when the file cannot be written, and leaves nothing behind', function () {
    mkdir($this->dir . '/a/b', 0o777, true); // a folder where the file goes: the rename fails

    expect(fn() => @AtomicFile::replace($this->dir . '/a', 'x'))->toThrow(RuntimeException::class, "whitelabel: cannot write {$this->dir}/a")
        ->and(scandir($this->dir))->toBe(['.', '..', 'a']);
});

it('names a content by the first sixteen characters of its checksum', function () {
    expect(AtomicFile::hash('abc'))->toBe('ba7816bf8f01cfea');
});
