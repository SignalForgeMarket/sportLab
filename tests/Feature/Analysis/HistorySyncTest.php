<?php

use App\Analysis\History\HistorySync;
use App\Analysis\League;
use App\Models\Game;
use App\Models\HistorySync as SyncRow;
use App\Models\TeamRating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Analysis\EspnFixtures as F;

function nflWeekOne(): array
{
    return F::scoreboard([
        F::event('901', '2026-09-10T00:20Z',
            F::competitor('1', 'BUF', 'home', 31, [], [7, 7, 10, 7]),
            F::competitor('2', 'MIA', 'away', 10, [], [0, 3, 7, 0]),
            completed: true),
        F::event('902', '2026-09-13T17:00Z',
            F::competitor('3', 'NE', 'home', 17),
            F::competitor('4', 'NYJ', 'away', 20),
            completed: true),
        // Not played yet: left out of the history.
        F::event('903', '2026-09-14T17:00Z',
            F::competitor('5', 'KC', 'home'),
            F::competitor('6', 'DEN', 'away')),
        // The Pro Bowl is not a real result.
        F::event('904', '2026-09-15T17:00Z',
            F::competitor('98', 'AFC', 'home', 30),
            F::competitor('99', 'NFC', 'away', 20),
            completed: true),
    ], 2026, 2, 1);
}

it('syncs three NFL seasons week by week and rebuilds the ranks', function () {
    $today = CarbonImmutable::parse('2026-12-05', 'America/New_York');
    Http::fake([
        F::SITE.'/football/nfl/scoreboard?dates=2026&seasontype=2&week=1&limit=500' => Http::response(nflWeekOne()),
        F::SITE.'/football/nfl/scoreboard?dates=2026&seasontype=2&week=2&limit=500' => Http::response('down', 500),
        F::SITE.'/football/nfl/scoreboard*' => Http::response(['events' => []]),
    ]);
    $sync = app(HistorySync::class);
    $league = League::get('football/nfl');

    $result = $sync->sync($league, $today);

    // 3 seasons x (18 + 5) weeks, one failed.
    expect($result)->toBe(['periods' => 68, 'games' => 2, 'teams' => 4]);
    expect(Game::query()->where('sport', 'football/nfl')->count())->toBe(2);
    $game = Game::query()->where('espn_id', '901')->sole();
    expect($game->season)->toBe(2026)
        ->and($game->day->format('Y-m-d'))->toBe('2026-09-09')
        ->and($game->home_periods)->toBe([7, 7, 10, 7])
        ->and($game->away_periods)->toBe([0, 3, 7, 0]);

    expect(SyncRow::query()->where('period', 'w:2024:2:1')->sole()->final)->toBeTrue()
        ->and(SyncRow::query()->where('period', 'w:2026:2:1')->sole())
        ->final->toBeFalse()
        ->games->toBe(2)
        ->and(SyncRow::query()->where('period', 'w:2026:2:2')->exists())->toBeFalse();

    $ranks = TeamRating::query()->where('sport', 'football/nfl')->pluck('rank', 'team_id')->all();
    expect($ranks)->toHaveCount(4)
        ->and($ranks['1'])->toBe(1)
        ->and($ranks['2'])->toBe(4)
        ->and(TeamRating::query()->where('team_id', '1')->sole()->rated_teams)->toBe(4);

    // A second run reads only the current season (past seasons are final).
    $again = $sync->sync($league, $today);
    expect($again['periods'])->toBe(22)
        ->and($again['teams'])->toBe(4);
});

it('gives football seasons from March to the end of February', function () {
    $windows = app(HistorySync::class)->seasonWindows(
        League::get('football/nfl'),
        CarbonImmutable::parse('2026-12-05', 'America/New_York'),
    );

    expect(array_map(fn (array $w) => [$w[0], $w[1]->format('Y-m-d'), $w[2]->format('Y-m-d')], $windows))->toBe([
        [2024, '2024-03-01', '2025-02-28'],
        [2025, '2025-03-01', '2026-02-28'],
        [2026, '2026-03-01', '2026-12-05'],
    ]);
});

it('adds the college football group to each week url', function () {
    $periods = app(HistorySync::class)->periods(
        League::get('football/college-football'),
        CarbonImmutable::parse('2026-12-05', 'America/New_York'),
    );

    expect($periods)->toHaveCount(3 * 17)
        ->and($periods[0])->toBe([
            'period' => 'w:2024:2:1',
            'url' => F::SITE.'/football/college-football/scoreboard?dates=2024&seasontype=2&week=1&limit=500&groups=80',
            'season' => 2024,
            'final' => true,
        ]);
});

it('syncs a daily league day by day', function () {
    config(['analysis.leagues.hockey/nhl.history_seasons' => 1]);
    $today = CarbonImmutable::parse('2026-10-03', 'America/New_York');
    Http::fake([
        F::SITE.'/hockey/nhl/scoreboard?dates=20261001&limit=100' => Http::response(F::scoreboard([
            F::event('501', '2026-10-01T23:00Z',
                F::competitor('10', 'BOS', 'home', 3, [], [1, 1, 1]),
                F::competitor('11', 'TOR', 'away', 2, [], [0, 2, 0]),
                completed: true),
        ])),
        F::SITE.'/hockey/nhl/scoreboard*' => Http::response(['events' => []]),
    ]);

    $result = app(HistorySync::class)->sync(League::get('hockey/nhl'), $today);

    expect($result)->toBe(['periods' => 3, 'games' => 1, 'teams' => 2])
        ->and(SyncRow::query()->orderBy('period')->pluck('final', 'period')->all())
        ->toBe(['d:2026-10-01' => true, 'd:2026-10-02' => false, 'd:2026-10-03' => false])
        ->and(TeamRating::query()->where('team_id', '10')->sole()->rank)->toBe(1);
});

it('has no daily period before the season opens', function () {
    config(['analysis.leagues.basketball/nba.history_seasons' => 1]);

    $periods = app(HistorySync::class)->periods(
        League::get('basketball/nba'),
        CarbonImmutable::parse('2026-10-05', 'America/New_York'),
    );

    expect($periods)->toBe([]);
});

it('syncs a soccer league month by month with goals per half', function () {
    $today = CarbonImmutable::parse('2026-12-05', 'America/New_York');
    $goal = fn (string $team, string $clock, float $seconds) => [
        'scoringPlay' => true,
        'team' => ['id' => $team],
        'clock' => ['displayValue' => $clock, 'value' => $seconds],
    ];
    Http::fake([
        F::SITE.'/soccer/eng.1/scoreboard?dates=202611&limit=500' => Http::response(F::scoreboard([
            F::event('7001', '2026-11-08T15:00Z',
                F::competitor('359', 'ARS', 'home', 2),
                F::competitor('360', 'MUN', 'away', 1),
                completed: true,
                extra: ['details' => [
                    $goal('359', "12'", 720),
                    $goal('360', "45'+2'", 2820),
                    $goal('359', "88'", 5280),
                ]]),
        ])),
        F::SITE.'/soccer/eng.1/scoreboard*' => Http::response(['events' => []]),
    ]);

    $result = app(HistorySync::class)->sync(League::get('soccer/eng.1'), $today);

    // July 2025 to June 2026, then July to December 2026.
    expect($result)->toBe(['periods' => 18, 'games' => 1, 'teams' => 2]);
    $game = Game::query()->where('espn_id', '7001')->sole();
    expect($game->home_periods)->toBe([1, 1])
        ->and($game->away_periods)->toBe([1, 0])
        ->and(SyncRow::query()->where('period', 'm:202511')->sole()->final)->toBeTrue()
        ->and(SyncRow::query()->where('period', 'm:202612')->sole()->final)->toBeFalse();
});
