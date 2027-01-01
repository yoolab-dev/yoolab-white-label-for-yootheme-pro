<?php

declare(strict_types=1);

use WhiteLabel\Settings;

/**
 * "Hide the technical panels from clients", as the two forms save it and as the server's constant says it. The rule stands in
 * three places (Settings, and the two entry files for a damaged installation), and every one must read a value the same way.
 */
const HIDE_TECHNICAL = [
    'yes' => [true, 1, '1', 'true', 'yes', 'on', 'On', ' yes '],
    'no' => [false, 0, '0', 'false', 'FALSE', 'no', 'No', 'off', ' off '],
    // Nobody can tell what was meant, so the panels stay hidden. Neither form saves an empty value.
    'unreadable' => ['sim', 'nao', 'fasle', 'no!', 2, '', ' ', null, [], ['0'], [false]],
];

/** Whether a client's save is refused, for each saved value. */
function damagedInstallation(string $cms, array $saved, mixed ...$constant): mixed
{
    $run = proc_open([PHP_BINARY, dirname(__DIR__) . '/Support/damaged-installation.php', $cms, ...array_map(json_encode(...), [$saved, ...$constant])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    [$said, $wrong] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
    proc_close($run);

    return json_decode($said, true) ?? throw new RuntimeException($said . $wrong);
}

it('hides the panels unless the value is a clear no', function (string $kind) {
    foreach (HIDE_TECHNICAL[$kind] as $value) {
        expect([$value, Settings::from(['hide_technical' => $value])->hideTechnical])->toBe([$value, $kind !== 'no'])
            ->and([$value, Settings::from(['hide_technical' => $kind === 'no'], ['hide_technical' => $value])->hideTechnical])->toBe([$value, $kind !== 'no']);
    }
})->with(array_keys(HIDE_TECHNICAL));

it('reads the saved value the same way when the plugin is damaged', function (string $cms, string $kind) {
    expect(damagedInstallation($cms, HIDE_TECHNICAL[$kind]))->toBe(array_fill(0, count(HIDE_TECHNICAL[$kind]), $kind !== 'no'));
})->with(['wordpress', 'joomla'], array_keys(HIDE_TECHNICAL));

it('reads the constant the same way when the plugin is damaged, whatever is saved', function (string $cms, mixed $value, bool $hidden) {
    expect(damagedInstallation($cms, [true, false], $value))->toBe([$hidden, $hidden]);
})->with(['wordpress', 'joomla'], [
    'yes' => [true, true], 'no' => [false, false], 'no as a word' => ['No', false], 'zero' => ['0', false],
    'unreadable' => ['sim', true], 'a list' => [['0'], true], 'empty' => ['', true], 'nothing' => [null, true],
]);

it('leaves the other switch as it was: what cannot be read counts as no', function (mixed $value, bool $hidden) {
    expect(Settings::from(['hide_help' => $value])->hideHelp)->toBe($hidden);
})->with([[true, true], ['1', true], ['yes', true], [null, true], [false, false], ['0', false], ['', false], ['sim', false], [['1'], false]]);
