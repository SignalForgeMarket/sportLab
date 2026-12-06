<?php

use App\Analysis\Support\Json;

it('reads an array or gives an empty one', function () {
    expect(Json::obj(['a' => 1]))->toBe(['a' => 1])
        ->and(Json::obj('text'))->toBe([])
        ->and(Json::obj(null))->toBe([]);
});

it('reads only lists', function () {
    expect(Json::list([1, 2]))->toBe([1, 2])
        ->and(Json::list(['a' => 1]))->toBe([])
        ->and(Json::list('x'))->toBe([]);
});

it('reads text', function (mixed $value, ?string $expected) {
    expect(Json::text($value))->toBe($expected);
})->with([
    'int' => [8, '8'],
    'float' => [8.5, '8.5'],
    'trimmed string' => ['  Bills ', 'Bills'],
    'blank string' => ['   ', null],
    'array' => [[1], null],
    'null' => [null, null],
]);

it('reads integers', function (mixed $value, ?int $expected) {
    expect(Json::int($value))->toBe($expected);
})->with([
    'int' => [8, 8],
    'float' => [8.9, 8],
    'string' => ['8', 8],
    'plus sign' => ['+8', 8],
    'minus with spaces' => [' -3 ', -3],
    'decimal string' => ['8.5', null],
    'word' => ['eight', null],
    'null' => [null, null],
]);

it('rounds numbers', function (mixed $value, ?int $expected) {
    expect(Json::rounded($value))->toBe($expected);
})->with([
    'int' => [7, 7],
    'float' => [7.5, 8],
    'string' => [' 8.4 ', 8],
    'word' => ['warm', null],
    'bool' => [true, null],
]);

it('reads floats', function (mixed $value, ?float $expected) {
    expect(Json::float($value))->toBe($expected);
})->with([
    'int' => [3, 3.0],
    'float' => [2.5, 2.5],
    'string' => [' 1.25 ', 1.25],
    'word' => ['abc', null],
    'null' => [null, null],
]);
