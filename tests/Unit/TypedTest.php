<?php

declare(strict_types=1);

use WhiteLabel\Typed;

it('reads a number, or nothing', function (mixed $value, int $expected) {
    expect(Typed::int($value))->toBe($expected);
})->with([[5, 5], ['12', 12], [-3, -3], ['2.9', 2], ['', 0], ['5 OR 1=1', 0], [null, 0], [true, 0], [['5'], 0], [new stdClass(), 0]]);

it('reads a text, or an empty one', function (mixed $value, string $expected) {
    expect(Typed::string($value))->toBe($expected);
})->with([['a', 'a'], [5, '5'], [true, '1'], [null, ''], [['a'], ''], [new stdClass(), '']]);

it('reads the text of an object that has one', function () {
    expect(Typed::string(new class implements Stringable {
        public function __toString(): string
        {
            return 'text';
        }
    }))->toBe('text');
});

it('reads names and values from an array or an object, and nothing from the rest', function (mixed $value, array $expected) {
    expect(Typed::map($value))->toBe($expected);
})->with([
    [['a' => 1, 'b' => null], ['a' => 1, 'b' => null]],
    [(object) ['a' => [1]], ['a' => [1]]],
    [[], []], [null, []], ['text', []], [5, []],
]);
