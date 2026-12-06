<?php

use App\Analysis\Elo\Elo;
use App\Analysis\League;

function eloTestGame(string $day, string $home, string $away, int $hs, int $as, bool $neutral = false): array
{
    return ['day' => $day, 'home_id' => $home, 'away_id' => $away, 'home_score' => $hs, 'away_score' => $as, 'neutral' => $neutral];
}

it('gives the expected score', function () {
    expect(Elo::expected(1500, 1500, 0))->toBe(0.5)
        ->and(Elo::expected(1500, 1500, 400))->toEqualWithDelta(10 / 11, 1e-12)
        ->and(Elo::expected(1400, 1800, 0))->toEqualWithDelta(1 / 11, 1e-12);
});

it('shifts points for each family', function (string $sport, int $hs, int $as, bool $neutral, float $shift) {
    $game = ['home_score' => $hs, 'away_score' => $as, 'neutral' => $neutral];

    expect(Elo::shift(League::get($sport), 1500, 1500, $game))->toEqualWithDelta($shift, 1e-9);
})->with([
    'nfl home win' => ['football/nfl', 7, 3, false, 13.588423265710887],
    'nfl home loss' => ['football/nfl', 3, 7, false, -18.712124835400715],
    'nfl neutral tie' => ['football/nfl', 10, 10, true, 0.0],
    'soccer one goal' => ['soccer/eng.1', 1, 0, false, 8.150675388313363],
    'soccer two goals' => ['soccer/eng.1', 2, 0, false, 12.226013082470047],
    'soccer neutral rout' => ['soccer/eng.1', 4, 0, true, 18.75],
    'soccer home draw' => ['soccer/eng.1', 1, 1, false, -1.8493246116866358],
    'nba home win' => ['basketball/nba', 110, 100, false, 7.8736102594447175],
    'nba home loss' => ['basketball/nba', 100, 110, false, -13.178495647738316],
    'nba tie counts as a loss' => ['basketball/nba', 100, 100, false, -4.077633226309054],
    'nhl home win' => ['hockey/nhl', 3, 1, false, 4.347894773768214],
    'nhl tie' => ['hockey/nhl', 2, 2, false, -3.6793081351221226],
]);

it('rates and ranks a football season', function () {
    $nfl = League::get('football/nfl');
    $season = [
        eloTestGame('2026-09-15', 'C', 'A', 30, 10),
        eloTestGame('2026-09-08', 'A', 'B', 24, 3),
    ];

    $out = Elo::rate($nfl, [$season]);

    $a = Elo::shift($nfl, 1500, 1500, $season[1]);
    $b = 1500 - $a;
    $a += 1500;
    $c = Elo::shift($nfl, 1500, $a, $season[0]);

    expect($out['A']['rating'])->toEqualWithDelta($a - $c, 1e-9)
        ->and($out['B']['rating'])->toEqualWithDelta($b, 1e-9)
        ->and($out['C']['rating'])->toEqualWithDelta(1500 + $c, 1e-9)
        ->and($out['C'])->toMatchArray(['games' => 1, 'rank' => 1, 'rated' => 3])
        ->and($out['A'])->toMatchArray(['games' => 2, 'rank' => 2, 'rated' => 3])
        ->and($out['B'])->toMatchArray(['games' => 1, 'rank' => 3, 'rated' => 3]);
});

it('carries part of the rating into a new season', function () {
    $nfl = League::get('football/nfl');
    $first = [eloTestGame('2025-09-08', 'A', 'B', 24, 3)];
    $second = [eloTestGame('2026-09-10', 'C', 'D', 20, 17)];

    $one = Elo::rate($nfl, [$first]);
    $two = Elo::rate($nfl, [$first, $second]);

    expect($two['A']['rating'])->toEqualWithDelta(1500 + (2 / 3) * ($one['A']['rating'] - 1500), 1e-9)
        ->and($two['A'])->toMatchArray(['games' => 0, 'rank' => null, 'rated' => null])
        ->and($two['C'])->toMatchArray(['games' => 1, 'rank' => 1, 'rated' => 2])
        ->and($two['D'])->toMatchArray(['games' => 1, 'rank' => 2, 'rated' => 2]);
});

it('ranks every rated team before the first game of a season', function () {
    $epl = League::get('soccer/eng.1');

    $out = Elo::rate($epl, [[eloTestGame('2025-08-16', '359', '360', 3, 0)], []]);

    expect($out['359'])->toMatchArray(['games' => 0, 'rank' => 1, 'rated' => 2])
        ->and($out['360'])->toMatchArray(['games' => 0, 'rank' => 2, 'rated' => 2])
        ->and($out['359']['rating'])->toBeGreaterThan(1500.0);
});

it('ranks only teams with enough games in college basketball', function () {
    $ncaab = League::get('basketball/mens-college-basketball');
    $games = [
        eloTestGame('2025-11-03', 'duke', 'small', 90, 50),
        eloTestGame('2025-11-10', 'duke', 'unc', 80, 70),
        eloTestGame('2025-12-01', 'unc', 'duke', 75, 72),
        eloTestGame('2026-01-10', 'unc', 'duke', 60, 66),
    ];
    $season2 = [eloTestGame('2026-11-04', 'unc', 'duke', 70, 65)];

    $out = Elo::rate($ncaab, [$games, $season2]);

    expect($out['small'])->toMatchArray(['games' => 0, 'rank' => null, 'rated' => null])
        ->and($out['duke'])->toMatchArray(['games' => 1, 'rated' => 2])
        ->and($out['unc'])->toMatchArray(['games' => 1, 'rated' => 2])
        ->and([$out['duke']['rank'], $out['unc']['rank']])->toEqualCanonicalizing([1, 2]);
});

it('ranks every team in the NBA', function () {
    $out = Elo::rate(League::get('basketball/nba'), [[eloTestGame('2026-10-21', 'BOS', 'NY', 110, 100)]]);

    expect($out['BOS'])->toMatchArray(['games' => 1, 'rank' => 1, 'rated' => 2])
        ->and($out['NY'])->toMatchArray(['games' => 1, 'rank' => 2, 'rated' => 2]);
});

it('rates nothing with no games', function () {
    expect(Elo::rate(League::get('hockey/nhl'), []))->toBe([]);
});
