<?php

declare(strict_types=1);

/** The minimums a WordPress site must meet are written in the plugin's header: WordPress reads them there, the build copies them into the update file. */
beforeEach(function () {
    $root = dirname(__DIR__, 2);
    $this->header = function (string $name) use ($root): string {
        preg_match('/^ \* ' . $name . ': (\S+)$/m', (string) file_get_contents($root . '/build/wordpress/yoolab-white-label-for-yootheme-pro.php'), $found);

        return $found[1] ?? '';
    };
    $this->file = fn(string $name): string => (string) file_get_contents($root . '/' . $name);
});

it('asks for the WordPress version the README names', function () {
    expect(($this->header)('Requires at least'))->toMatch('/^\d+\.\d+$/')
        ->and(($this->file)('README.md'))->toContain('| WordPress | ' . ($this->header)('Requires at least') . ' |');
});

it('was tested on a WordPress that is not older than the one it asks for', function () {
    preg_match('/^wp_tested="([\d.]+)"/m', ($this->file)('bin/build.sh'), $tested);

    expect(version_compare($tested[1] ?? '0', ($this->header)('Requires at least'), '>='))->toBeTrue();
});

it('asks for the PHP version of composer.json and the README', function () {
    expect('>=' . ($this->header)('Requires PHP'))->toBe(json_decode(($this->file)('composer.json'), true)['require']['php'])
        ->and(($this->file)('README.md'))->toContain('| PHP | ' . ($this->header)('Requires PHP') . ' |');
});
