<?php

use App\Analysis\Weather;

it('rates the weather impact', function (?int $temp, ?int $gust, ?int $rain, ?string $expected) {
    expect(Weather::impact($temp, $gust, $rain))->toBe($expected);
})->with([
    'no data' => [null, null, null, null],
    'strong gust' => [60, 25, 0, 'high'],
    'heavy rain' => [null, null, 60, 'high'],
    'deep cold' => [25, null, null, 'high'],
    'some gust' => [60, 15, 10, 'medium'],
    'some rain' => [null, null, 30, 'medium'],
    'cold' => [40, null, null, 'medium'],
    'mild' => [65, 5, 10, 'low'],
    'only gust, calm' => [null, 3, null, 'low'],
]);

it('gives no weather indoors', function (bool $indoor, bool $indoorSport) {
    expect(Weather::parse(['gameInfo' => ['weather' => ['temperature' => 10]]], $indoor, $indoorSport))->toBe([
        'indoor' => true, 'temperature_f' => null, 'gust_mph' => null, 'precipitation_pct' => null, 'impact' => null,
    ]);
})->with([
    'dome' => [true, false],
    'indoor sport' => [false, true],
]);

it('reads the game info weather', function () {
    $summary = ['gameInfo' => ['weather' => ['temperature' => 33.6, 'gust' => '12', 'precipitation' => 20]]];

    expect(Weather::parse($summary, false, false))->toBe([
        'indoor' => false, 'temperature_f' => 34, 'gust_mph' => 12, 'precipitation_pct' => 20, 'impact' => 'medium',
    ]);
});

it('falls back to the top level weather', function () {
    $summary = ['weather' => ['temperature' => 70, 'gust' => 30]];

    expect(Weather::parse($summary, false, false))->toBe([
        'indoor' => false, 'temperature_f' => 70, 'gust_mph' => 30, 'precipitation_pct' => null, 'impact' => 'high',
    ]);
});

it('gives no impact with no forecast', function () {
    expect(Weather::parse('bad payload', false, false))->toBe([
        'indoor' => false, 'temperature_f' => null, 'gust_mph' => null, 'precipitation_pct' => null, 'impact' => null,
    ]);
});
