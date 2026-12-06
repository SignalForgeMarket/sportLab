<?php

use App\Analysis\Support\Day;
use Carbon\CarbonImmutable;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('uses the configured timezone', function () {
    config(['analysis.timezone' => 'America/Chicago']);

    expect(Day::tz())->toBe('America/Chicago');
});

it('falls back to New York when the timezone is not text', function () {
    config(['analysis.timezone' => null]);

    expect(Day::tz())->toBe('America/New_York');
});

it('gives today in Eastern time', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30T03:00:00Z'));

    $today = Day::today();

    expect($today->format('Y-m-d H:i:s'))->toBe('2026-11-29 00:00:00')
        ->and($today->timezoneName)->toBe('America/New_York');
});

it('parses an ESPN time into the Eastern day', function () {
    expect(Day::iso(Day::parse('2026-11-30T01:30Z')))->toBe('2026-11-29')
        ->and(Day::iso(Day::parse('2026-11-29T16:30Z')))->toBe('2026-11-29');
});

it('parses a plain day', function () {
    $day = Day::parse('2026-02-28');

    expect(Day::iso($day))->toBe('2026-02-28')
        ->and($day->format('H:i'))->toBe('00:00')
        ->and($day->timezoneName)->toBe('America/New_York');
});

it('rejects empty and invalid values', function (?string $value) {
    expect(Day::parse($value))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [''],
    'ten chars, not a date' => ['abcdefghij'],
    'overflowing day' => ['2026-02-30'],
    'unparseable time' => ['not a date at all'],
]);

it('gives null iso for no day', function () {
    expect(Day::iso(null))->toBeNull();
});
