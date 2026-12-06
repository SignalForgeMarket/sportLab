<?php

use App\Analysis\League;
use Carbon\CarbonImmutable;

it('finds a league, soccer keys with dots included', function () {
    $nfl = League::find('football/nfl');
    $epl = League::find('soccer/eng.1');

    expect($nfl->sport)->toBe('football/nfl')
        ->and($nfl->label())->toBe('NFL')
        ->and($epl->label())->toBe('Premier League');
});

it('finds nothing for an unknown sport', function () {
    expect(League::find('football/xfl'))->toBeNull();
});

it('ignores a config key without a slash', function () {
    config(['analysis.leagues' => ['nfl' => ['label' => 'NFL']]]);

    expect(League::find('nfl'))->toBeNull();
});

it('throws for an unknown league', function () {
    League::get('curling/world');
})->throws(InvalidArgumentException::class, 'Unknown league curling/world');

it('lists every league in config order', function () {
    $all = League::all();

    expect(array_keys($all))->toBe(array_keys(config('analysis.leagues')))
        ->and(array_key_first($all))->toBe('football/nfl')
        ->and($all['soccer/usa.1'])->toBeInstanceOf(League::class)
        ->and($all['soccer/usa.1']->label())->toBe('MLS');
});

it('reads the NFL settings', function () {
    $nfl = League::get('football/nfl');

    expect($nfl->family())->toBe('football')
        ->and($nfl->isFootball())->toBeTrue()
        ->and($nfl->isDaily())->toBeFalse()
        ->and($nfl->isSoccer())->toBeFalse()
        ->and($nfl->isBasketball())->toBeFalse()
        ->and($nfl->category())->toBe('football')
        ->and($nfl->periods())->toBe(4)
        ->and($nfl->hasDepthChart())->toBeTrue()
        ->and($nfl->indoorSport())->toBeFalse()
        ->and($nfl->historySeasons())->toBe(3)
        ->and($nfl->stakesRule())->toBe('nfl')
        ->and($nfl->tieLetter())->toBe('T')
        ->and($nfl->elo())->toBe(['k' => 20.0, 'home' => 48.0, 'carry' => 2 / 3])
        ->and($nfl->setting('regular_weeks'))->toBe(18)
        ->and($nfl->setting('missing', 'fallback'))->toBe('fallback');
});

it('reads the NBA settings', function () {
    $nba = League::get('basketball/nba');

    expect($nba->isDaily())->toBeTrue()
        ->and($nba->isBasketball())->toBeTrue()
        ->and($nba->category())->toBe('basketball')
        ->and($nba->indoorSport())->toBeTrue()
        ->and($nba->dailyOpen())->toBe([10, 20])
        ->and($nba->dailyClose())->toBe([6, 25]);
});

it('reads the soccer settings', function () {
    $epl = League::get('soccer/eng.1');

    expect($epl->isSoccer())->toBeTrue()
        ->and($epl->tieLetter())->toBe('D')
        ->and($epl->category())->toBe('soccer')
        ->and($epl->hasDepthChart())->toBeFalse()
        ->and($epl->soccerStartMonth())->toBe(7)
        ->and(League::get('soccer/usa.1')->soccerStartMonth())->toBe(1);
});

it('defaults the soccer start month to July', function () {
    $league = new League('soccer/xyz.1', ['family' => 'soccer']);

    expect($league->soccerStartMonth())->toBe(7)
        ->and($league->seasonOf(CarbonImmutable::parse('2026-06-30')))->toBe(2025);
});

it('names the season by the year it started', function (string $sport, string $day, int $season) {
    expect(League::get($sport)->seasonOf(CarbonImmutable::parse($day)))->toBe($season);
})->with([
    'nfl september' => ['football/nfl', '2026-09-10', 2026],
    'nfl march' => ['football/nfl', '2027-03-01', 2027],
    'nfl playoffs' => ['football/nfl', '2027-02-07', 2026],
    'nba opener' => ['basketball/nba', '2026-10-21', 2026],
    'nba spring' => ['basketball/nba', '2027-04-10', 2026],
    'ncaab november' => ['basketball/mens-college-basketball', '2026-11-03', 2026],
    'ncaab october' => ['basketball/mens-college-basketball', '2026-10-31', 2025],
    'epl august' => ['soccer/eng.1', '2026-08-15', 2026],
    'epl may' => ['soccer/eng.1', '2027-05-20', 2026],
    'mls march' => ['soccer/usa.1', '2026-03-01', 2026],
    'mls november' => ['soccer/usa.1', '2026-11-01', 2026],
]);
