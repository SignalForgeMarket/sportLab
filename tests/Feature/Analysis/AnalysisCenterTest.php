<?php

use App\Analysis\AnalysisCenter;
use App\Analysis\League;
use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Analysis\EspnFixtures as F;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00', 'America/New_York'));
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

/**
 * NFL, Sunday 2026-12-06: MIA at BUF (outdoor, windy) and NYJ at NE (indoor).
 */
function fakeNfl(): void
{
    $sb = F::scoreboard([
        F::event('401', '2026-12-06T18:00Z',
            F::competitor('1', 'BUF', 'home', null, ['total' => '10-2', 'home' => '6-0', 'road' => '4-2']),
            F::competitor('2', 'MIA', 'away')),
        F::event('402', '2026-12-06T21:25Z',
            F::competitor('3', 'NE', 'home', null, ['total' => '5-7', 'home' => '3-3', 'road' => '2-4']),
            F::competitor('4', 'NYJ', 'away', null, ['total' => '4-8', 'home' => '2-4', 'road' => '2-4']),
            extra: ['venue' => ['fullName' => 'Dome', 'indoor' => true]]),
    ], 2026, 3, 14);
    Http::fake([
        F::SITE.'/football/nfl/scoreboard?limit=500&dates=20261206' => Http::response($sb),
        F::SITE.'/football/nfl/summary?event=401' => Http::response(F::summary([
            '1' => [['q1', 'Josh Allen', 'Out'], ['b9', 'Bench Guy', 'Questionable']],
            '2' => [['t1', 'Tua', 'Doubtful']],
        ], ['temperature' => 50, 'gust' => 30, 'precipitation' => 10])),
        F::SITE.'/football/nfl/summary?event=402' => Http::response('x', 500),
        // Box scores of the history games.
        F::SITE.'/football/nfl/summary?event=301' => Http::response(F::boxscore(['1' => [['w1', true]], '2' => [['t1', true]]])),
        F::SITE.'/football/nfl/summary?event=302' => Http::response(F::boxscore(['1' => [['q1', true]]])),
        F::SITE.'/football/nfl/summary?event=303' => Http::response('x', 500),
        F::SITE.'/football/nfl/summary?event=304' => Http::response(F::boxscore(['2' => [['t1', true]]])),
        F::SITE.'/football/nfl/teams/1/depthcharts' => Http::response(F::depthChart([
            'qb' => ['Josh Allen', 'Backup QB'],
            'wr1' => ['Some WR'],
        ])),
        F::SITE.'/football/nfl/teams/*/depthcharts' => Http::response('x', 500),
        F::STANDINGS.'/football/nfl/standings?level=3' => Http::response(F::standings(['1' => '10-2', '2' => '6-6', '3' => '5-7'])),
    ]);

    F::game('football/nfl', '301', 2026, '2026-11-29', '1', '2', 24, 20, [7, 7, 3, 7], [0, 10, 3, 7]);
    F::game('football/nfl', '302', 2026, '2026-11-22', '3', '1', 27, 30);
    F::game('football/nfl', '303', 2026, '2026-11-15', '1', '4', 10, 13);
    F::game('football/nfl', '304', 2026, '2026-11-30', '2', '3', 17, 17);
    // Another season and another league are not today's form.
    F::game('football/nfl', '201', 2025, '2025-11-29', '1', '2', 3, 0);
    F::game('basketball/nba', '305', 2026, '2026-11-29', '1', '2', 99, 98);
    F::rating('football/nfl', '1', 3);
}

it('lists the NFL games of a day with form, ranks, injuries, weather, stakes and marks', function () {
    fakeNfl();
    GameMark::query()->create(['user_id' => $this->admin->id, 'sport' => 'football/nfl', 'espn_id' => '401']);

    $response = $this->getJson('/analysis/games?sport=football/nfl&day=2026-12-06')->assertOk();

    $response->assertJson([
        'sport' => 'football/nfl',
        'league' => 'NFL',
        'category' => 'football',
        'periods' => 4,
        'date' => '2026-12-06',
        'season_year' => 2026,
        'season_type' => 3,
        'week' => 14,
    ]);
    expect($response->json('games'))->toHaveCount(2);

    $game = $response->json('games.0');
    expect($game)->toMatchArray([
        'espn_id' => '401',
        'start_time' => '2026-12-06T18:00Z',
        'venue' => 'Big Stadium',
        'broadcast' => 'CBS',
        'state' => 'pre',
        'neutral' => false,
        'marked' => true,
        'weather' => ['indoor' => false, 'temperature_f' => 50, 'gust_mph' => 30, 'precipitation_pct' => 10, 'impact' => 'high'],
    ]);

    $home = $game['home'];
    expect($home)->toMatchArray([
        'id' => '1',
        'abbr' => 'BUF',
        'name' => 'BUF Team',
        'home' => true,
        'elo_rank' => 3,
        'rated_teams' => 32,
        'record' => '10-2',
        'condition_record' => '6-0',
        'streak' => 'W2',
        'last_five' => ['W', 'W', 'L'],
        'points_for' => 21.3,
        'points_against' => 20.0,
        // BUF is the only team with an Elo rank in the fixture.
        'offense_rank' => 1,
        'defense_rank' => 1,
        'unit_teams' => 1,
        'rest_days' => 7,
        'last_game' => '2026-11-29',
        'injury_count' => 2,
        'lineup_published' => null,
    ])
        ->and($home['top_injury'])->toMatchArray([
            'name' => 'Josh Allen',
            'status_kind' => 'out',
            'importance' => 'high',
            'role' => 'starter',
            'depth_position' => 'QB',
            'depth' => 1,
            'return_date' => '2026-12-20',
        ])
        ->and($home['stakes'])->toMatchArray(['level' => 'high', 'reason' => 'postseason', 'kind' => 'seeds']);

    // No ESPN record: the record comes from the stored history.
    $away = $game['away'];
    expect($away)->toMatchArray([
        'id' => '2',
        'home' => false,
        'elo_rank' => null,
        'rated_teams' => null,
        'record' => '0-1-1',
        'condition_record' => '0-1',
        'streak' => 'T1',
        'last_five' => ['T', 'L'],
        'offense_rank' => null,
        'defense_rank' => null,
        'unit_teams' => null,
        'rest_days' => 6,
        'injury_count' => 1,
    ])
        // MIA has no depth chart: an unknown importance.
        ->and($away['top_injury'])->toMatchArray(['name' => 'Tua', 'status_kind' => 'doubtful', 'importance' => null]);

    $indoor = $response->json('games.1');
    expect($indoor['marked'])->toBeFalse()
        ->and($indoor['weather'])->toMatchArray(['indoor' => true, 'impact' => null])
        ->and($indoor['home']['top_injury'])->toBeNull()
        ->and($indoor['home']['stakes']['level'])->toBe('high')
        // NYJ is not in the standings.
        ->and($indoor['away']['stakes'])->toMatchArray(['level' => 'high', 'reason' => 'postseason', 'seed' => null])
        ->and($indoor['home']['streak'])->toBe('T1');

    // The summary is trimmed before it is cached.
    expect(Cache::get('espn:sum:football/nfl:401'))->toHaveKeys(['injuries', 'gameInfo'])
        ->not->toHaveKey('news');
});

it('reads the detail of one NFL game with absences and meetings', function () {
    fakeNfl();

    $response = $this->getJson('/analysis/games/401?sport=football/nfl&day=2026-12-06')->assertOk();

    expect($response->json('sport'))->toBe('football/nfl')
        ->and($response->json('periods'))->toBe(4)
        ->and($response->json('game.espn_id'))->toBe('401')
        ->and($response->json('away_regulars'))->toBeNull()
        ->and($response->json('home_regulars'))->toBeNull()
        // Only 301 has all four quarters listed.
        ->and($response->json('home_scoring.season.games'))->toBe(1)
        ->and($response->json('home_scoring.season.quarters_for'))->toBe([7, 7, 3, 7])
        ->and($response->json('away_scoring.season.games'))->toBe(1)
        ->and($response->json('head_to_head'))->toMatchArray([
            'away_wins' => 0,
            'home_wins' => 2,
            'ties' => 0,
            'seasons' => 3,
        ])
        ->and($response->json('home_recent.0'))->toMatchArray([
            'date' => '2026-11-29',
            'home' => true,
            'opponent_abbr' => 'T2',
            'own' => 24,
            'opp' => 20,
            'result' => 'W',
        ])
        ->and($response->json('head_to_head.meetings.0'))->toBe([
            'date' => '2026-11-29',
            'home_abbr' => 'BUF',
            'away_abbr' => 'MIA',
            'home_score' => 24,
            'away_score' => 20,
            'winner_abbr' => 'BUF',
        ]);

    // Josh Allen played on 11-22 and missed the 11-29 win; 11-15 has no box score.
    $allen = collect($response->json('home_injuries'))->firstWhere('name', 'Josh Allen');
    expect($allen)->toMatchArray([
        'tracked' => true,
        'last_played' => '2026-11-22',
        'games_missed' => 1,
        'record_without' => '1-0',
    ]);
    $bench = collect($response->json('home_injuries'))->firstWhere('name', 'Bench Guy');
    expect($bench)->toMatchArray(['tracked' => false, 'importance' => 'low', 'role' => 'not_listed']);
    expect($response->json('away_injuries.0'))->toMatchArray([
        'name' => 'Tua',
        'tracked' => true,
        'last_played' => '2026-11-30',
        'games_missed' => 0,
        'record_without' => null,
    ]);

    // The second game of the day is found past the first one.
    $this->getJson('/analysis/games/402?sport=football/nfl&day=2026-12-06')
        ->assertOk()
        ->assertJsonPath('game.espn_id', '402')
        ->assertJsonPath('game.home.record', '5-7');
});

it('answers 404 for a game that is not on that day', function () {
    fakeNfl();

    $this->getJson('/analysis/games/999?sport=football/nfl&day=2026-12-06')->assertNotFound();
});

it('lists NBA games in the regular season with simulated stakes and reads them from the cache after', function () {
    $sb = [
        'leagues' => [['season' => ['year' => 2027, 'type' => ['type' => 2]]]],
        'events' => [
            F::event('601', '2026-12-07T00:30Z',
                F::competitor('2', 'BOS', 'home', null, ['total' => '15-5', 'home' => '9-1', 'road' => '6-4']),
                F::competitor('18', 'NY', 'away', null, ['total' => '12-8', 'home' => '7-3', 'road' => '5-5'])),
        ],
    ];
    $records = [];
    foreach (range(1, 15) as $i) {
        $records[(string) (100 + $i)] = (10 - intdiv($i, 2)).'-'.(10 + intdiv($i, 2));
    }
    Http::fake([
        F::SITE.'/basketball/nba/scoreboard?dates=20261206&limit=100' => Http::response($sb),
        F::SITE.'/basketball/nba/summary?event=601' => Http::response(F::summary([
            '2' => [['j1', 'Jayson Tatum', 'Day-To-Day'], ['j2', 'Role Player', 'Out']],
        ])),
        F::SITE.'/basketball/nba/teams/2/depthcharts' => Http::response(F::depthChart([
            'sf' => ['Jayson Tatum'],
            'pf' => ['Starter PF', 'Role Player'],
        ])),
        F::SITE.'/basketball/nba/teams/18/depthcharts' => Http::response(F::depthChart(['pg' => ['Jalen Brunson']])),
        F::STANDINGS.'/basketball/nba/standings' => Http::response(
            F::standings(['2' => '15-5', '18' => '12-8'] + $records, 'Eastern Conference', null),
        ),
    ]);
    F::rating('basketball/nba', '2', 1, 30);
    F::rating('basketball/nba', '18', 7, 30);

    $response = $this->getJson('/analysis/games?sport=basketball/nba&day=2026-12-06')->assertOk();

    expect($response->json('season_year'))->toBe(2027)
        ->and($response->json('season_type'))->toBe(2)
        ->and($response->json('week'))->toBeNull()
        ->and($response->json('games.0.weather'))->toMatchArray(['indoor' => true, 'impact' => null])
        ->and($response->json('games.0.home'))->toMatchArray([
            'elo_rank' => 1,
            'rated_teams' => 30,
            'record' => '15-5',
            'condition_record' => '9-1',
            'streak' => null,
            'last_five' => [],
            'points_for' => null,
            'rest_days' => null,
            'last_game' => null,
            'injury_count' => 2,
        ])
        // Basketball: the second player at a position is medium; a starter is high.
        ->and($response->json('games.0.home.top_injury'))->toMatchArray(['name' => 'Jayson Tatum', 'importance' => 'high', 'role' => 'starter'])
        ->and($response->json('games.0.away.condition_record'))->toBe('5-5')
        ->and($response->json('games.0.away.injury_count'))->toBe(0);

    $stakes = $response->json('games.0.home.stakes');
    expect($stakes['kind'])->toBe('seeds')
        ->and($stakes['level'])->toBeIn(['high', 'medium', 'low', 'none'])
        ->and($stakes['line'])->toBe(10)
        ->and($stakes['group'])->toBe('Eastern Conference')
        ->and($stakes['seed'])->toBe(1);

    $sent = count(Http::recorded());
    $this->getJson('/analysis/games?sport=basketball/nba&day=2026-12-06')
        ->assertOk()
        ->assertJsonPath('games.0.home.stakes', $stakes);
    expect(count(Http::recorded()))->toBe($sent);
});

it('gives no stakes when the standings cannot be read, and today by default', function () {
    Http::fake([
        F::SITE.'/hockey/nhl/scoreboard?dates=20261206&limit=100' => Http::response(F::scoreboard([
            F::event('701', '2026-12-07T00:00Z', F::competitor('10', 'BOS', 'home'), F::competitor('11', 'TOR', 'away')),
        ])),
        F::SITE.'/hockey/nhl/summary?event=701' => Http::response(F::summary()),
        F::STANDINGS.'/hockey/nhl/standings?level=3' => Http::response('x', 503),
    ]);

    $this->getJson('/analysis/games?sport=hockey/nhl')
        ->assertOk()
        ->assertJsonPath('date', '2026-12-06')
        ->assertJsonPath('periods', 3)
        ->assertJsonPath('games.0.home.stakes', null)
        ->assertJsonPath('games.0.home.injury_count', 0)
        ->assertJsonPath('games.0.marked', false);
});

it('reads an empty day without standings', function () {
    Http::fake([
        F::SITE.'/football/college-football/scoreboard?limit=500&dates=20261206&groups=80' => Http::response(F::scoreboard([])),
    ]);

    $this->getJson('/analysis/games?sport=football/college-football&day=2026-12-06')
        ->assertOk()
        ->assertJsonPath('games', [])
        ->assertJsonPath('league', 'NCAAF');
    Http::assertSentCount(1);
});

it('keeps only the games of the day when ESPN sends every bowl', function () {
    $bowls = F::scoreboard([
        F::event('901', '2026-12-15T22:30Z', F::competitor('1', 'TLSA', 'home'), F::competitor('2', 'KENN', 'away')),
        // 21:00 Eastern on the 15th, already the 16th in UTC.
        F::event('902', '2026-12-16T02:00Z', F::competitor('3', 'UNT', 'home'), F::competitor('4', 'BUFF', 'away')),
        F::event('903', '2026-12-17T00:30Z', F::competitor('5', 'FRES', 'home'), F::competitor('6', 'USA', 'away')),
    ], 2026, 3, 1);
    Http::fake([
        F::SITE.'/football/college-football/scoreboard*' => Http::response($bowls),
        '*' => Http::response('x', 500),
    ]);
    $ids = fn (string $day) => $this->getJson("/analysis/games?sport=football/college-football&day={$day}")
        ->assertOk()
        ->json('games.*.espn_id');

    expect($ids('2026-12-14'))->toBe([])
        ->and($ids('2026-12-15'))->toBe(['901', '902'])
        ->and($ids('2026-12-16'))->toBe(['903']);
    $this->getJson('/analysis/games/903?sport=football/college-football&day=2026-12-14')->assertNotFound();
});

/**
 * Premier League, 2026-12-06: MUN at ARS (ARS lineup out, one regular
 * missing; MUN no lineup yet) and LIV at CHE (CHE lineup out, no history).
 */
function fakeSoccer(): void
{
    $starters = fn (string $p, array $ids) => array_map(fn ($i) => $p.$i, $ids);
    $sb = F::scoreboard([
        F::event('8001', '2026-12-06T15:00Z', F::competitor('359', 'ARS', 'home'), F::competitor('360', 'MUN', 'away')),
        F::event('8002', '2026-12-06T17:30Z', F::competitor('363', 'CHE', 'home'), F::competitor('364', 'LIV', 'away')),
    ], 2026, 1);
    $fakes = [
        F::SITE.'/soccer/eng.1/scoreboard?dates=20261206' => Http::response($sb),
        F::SITE.'/soccer/eng.1/summary?event=8001' => Http::response(F::soccerSummary([
            '359' => ['starters' => $starters('a', [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12])],
            '360' => ['starters' => $starters('m', [1, 2, 3, 4, 5])],
        ])),
        F::SITE.'/soccer/eng.1/summary?event=8002' => Http::response(F::soccerSummary([
            '363' => ['starters' => $starters('c', range(1, 11))],
        ])),
        F::STANDINGS.'/soccer/eng.1/standings' => Http::response(F::table([
            '359' => [2, 1, 0, 'Champions League'],
            '360' => [1, 1, 1, 'Champions League'],
            '363' => [1, 0, 2],
            '364' => [0, 2, 1, 'Relegation'],
        ])),
    ];
    // ARS played four league games, the same eleven starting each time.
    foreach ([7101 => '2026-11-01', 7102 => '2026-11-08', 7103 => '2026-11-15', 7104 => '2026-11-22'] as $id => $day) {
        F::game('soccer/eng.1', (string) $id, 2026, $day, '359', '900', 2, 2);
        $fakes[F::SITE."/soccer/eng.1/summary?event={$id}"] = Http::response(F::soccerSummary([
            '359' => ['starters' => $starters('a', range(1, 11)), 'subs' => ['a12']],
        ]));
    }
    Http::fake($fakes);
}

it('lists soccer games with lineups, missing regulars and table stakes', function () {
    fakeSoccer();

    $response = $this->getJson('/analysis/games?sport=soccer/eng.1&day=2026-12-06')->assertOk();

    expect($response->json('category'))->toBe('soccer')
        ->and($response->json('periods'))->toBe(2)
        ->and($response->json('games.0.weather'))->toBeNull();

    $ars = $response->json('games.0.home');
    expect($ars)->toMatchArray([
        'lineup_published' => true,
        'record' => '0-4-0',
        'condition_record' => '0-4-0',
        'streak' => 'D4',
        'last_five' => ['D', 'D', 'D', 'D'],
        'injury_count' => 1,
    ])
        ->and($ars['top_injury'])->toMatchArray([
            'name' => 'Player a11',
            'status' => 'Not in the starting lineup',
            'importance' => 'high',
            'starts' => 4,
            'position' => 'M',
        ])
        ->and($ars['stakes'])->toMatchArray(['kind' => 'table', 'seed' => 1, 'games_left' => 3])
        ->and($ars['stakes']['level'])->toBeIn(['high', 'medium', 'low', 'none'])
        ->and($ars['stakes']['zone'])->toBeIn(['title', 'top', 'bottom']);

    expect($response->json('games.0.away'))->toMatchArray(['lineup_published' => false, 'injury_count' => 0, 'record' => ''])
        ->and($response->json('games.1.home'))->toMatchArray(['lineup_published' => true, 'injury_count' => 0])
        ->and($response->json('games.1.away.lineup_published'))->toBeFalse();
});

it('reads the detail of a soccer game with regular starters', function () {
    fakeSoccer();

    $response = $this->getJson('/analysis/games/8001?sport=soccer/eng.1&day=2026-12-06')->assertOk();

    expect($response->json('home_regulars'))->toHaveCount(11)
        ->and($response->json('home_regulars.0'))->toMatchArray(['starts' => 4, 'games' => 4, 'position_name' => 'Midfielder'])
        ->and($response->json('away_regulars'))->toBe([])
        ->and($response->json('home_injuries.0'))->toMatchArray([
            'name' => 'Player a11',
            'tracked' => true,
            'last_played' => '2026-11-22',
            'games_missed' => 0,
        ])
        ->and($response->json('head_to_head.meetings'))->toBe([]);

    // CHE has a lineup but no history: no regulars, no absences.
    $this->getJson('/analysis/games/8002?sport=soccer/eng.1&day=2026-12-06')
        ->assertOk()
        ->assertJsonPath('home_regulars', [])
        ->assertJsonPath('home_injuries', [])
        ->assertJsonPath('game.home.lineup_published', true);
});

it('validates the league and the day', function () {
    Http::fake();

    $this->getJson('/analysis/games')->assertUnprocessable()->assertJsonValidationErrors('sport');
    $this->getJson('/analysis/games?sport=football/nfl&day=12/06/2026')->assertUnprocessable()->assertJsonValidationErrors('day');
    $this->getJson('/analysis/games?sport=football/nfl&day=2026-02-30')->assertUnprocessable();
    $this->getJson('/analysis/games?sport=curling/world')->assertStatus(400);
    $this->getJson('/analysis/games?sport=analysis')->assertStatus(400);
    $this->getJson('/analysis/games/1?sport=curling/world&day=2026-12-06')->assertStatus(400);
    $this->get('/analysis/games/abc?sport=football/nfl')->assertNotFound();
    Http::assertNothingSent();
});

it('lists every league tab and builds the scoreboard and standings urls', function () {
    $tabs = AnalysisCenter::leagueTabs();
    $center = app(AnalysisCenter::class);
    $day = CarbonImmutable::parse('2026-12-06', 'America/New_York');

    expect($tabs)->toHaveCount(count(League::all()))
        ->and($tabs[0])->toBe(['sport' => 'football/nfl', 'label' => 'NFL', 'category' => 'football'])
        ->and($center->scoreboardUrl(League::get('basketball/mens-college-basketball'), $day))
        ->toBe(F::SITE.'/basketball/mens-college-basketball/scoreboard?dates=20261206&groups=50&limit=400')
        ->and($center->standingsUrl(League::get('basketball/nba')))->toBe(F::STANDINGS.'/basketball/nba/standings')
        ->and($center->standingsUrl(League::get('hockey/nhl')))->toBe(F::STANDINGS.'/hockey/nhl/standings?level=3')
        ->and(AnalysisCenter::trimSummary(['injuries' => [], 'rosters' => [], 'boxscore' => []]))->toBe(['injuries' => [], 'rosters' => []]);
});

it('exports every game of the chosen leagues with its detail and a glossary', function () {
    fakeNfl();
    GameMark::query()->create(['user_id' => $this->admin->id, 'sport' => 'football/nfl', 'espn_id' => '401']);

    $response = $this->get('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="analysis-center-2026-12-06.json"');

    expect($response->json('date'))->toBe('2026-12-06')
        ->and($response->json('games_count'))->toBe(2)
        ->and($response->json('about.glossary'))->toHaveKeys(['team.elo_rank', 'team.offense_rank / defense_rank', 'detail.away_recent / home_recent'])
        ->and($response->json('leagues'))->toHaveCount(1)
        ->and($response->json('leagues.0.league'))->toBe('NFL')
        ->and($response->json('leagues_failed'))->toBe([]);

    $game = $response->json('leagues.0.games.0');
    expect($game['espn_id'])->toBe('401')
        ->and($game['marked'])->toBeTrue()
        ->and($game['home']['abbr'])->toBe('BUF')
        ->and($game['detail'])->toHaveKeys([
            'away_scoring', 'home_scoring', 'away_injuries', 'home_injuries',
            'head_to_head', 'away_recent', 'home_recent', 'away_regulars', 'home_regulars',
        ])
        ->and($game['detail'])->not->toHaveKeys(['game', 'sport', 'periods'])
        // The same detail the Analyze panel reads.
        ->and($game['detail']['head_to_head'])->toBe($this->getJson('/analysis/games/401?sport=football/nfl&day=2026-12-06')->json('head_to_head'))
        ->and($response->json('leagues.0.games.1.marked'))->toBeFalse();
});

it('refuses an export with no league or an unknown one', function () {
    $this->getJson('/analysis/export/download?day=2026-12-06')->assertUnprocessable();
    $this->getJson('/analysis/export/download?sports[]=football/xfl')->assertUnprocessable();
});

it('offers for the export only the leagues with games on the day', function () {
    $game = fn (string $id, string $time) => F::event($id, $time, F::competitor('1', 'AAA', 'home'), F::competitor('2', 'BBB', 'away'));
    Http::fake([
        F::SITE.'/football/nfl/scoreboard*' => Http::response(F::scoreboard([
            $game('401', '2026-12-06T18:00Z'),
            $game('402', '2026-12-06T21:25Z'),
        ], 2026, 2, 14)),
        // ESPN sends a bowl of another day: the league has no games today.
        F::SITE.'/football/college-football/scoreboard*' => Http::response(F::scoreboard([$game('901', '2026-12-15T22:30Z')], 2026, 3, 1)),
        F::SITE.'/hockey/nhl/scoreboard*' => Http::response('x', 500),
        F::SITE.'/soccer/eng.1/scoreboard*' => Http::response(F::scoreboard([$game('8001', '2026-12-06T15:00Z')], 2026, 1)),
        '*/scoreboard*' => Http::response(F::scoreboard([], 2026, 2)),
    ]);

    $this->getJson('/analysis/export/leagues?day=2026-12-06')
        ->assertOk()
        ->assertExactJson([
            'leagues' => [
                ['sport' => 'football/nfl', 'label' => 'NFL', 'category' => 'football', 'games' => 2],
                ['sport' => 'soccer/eng.1', 'label' => League::get('soccer/eng.1')->label(), 'category' => 'soccer', 'games' => 1],
            ],
            'failed' => ['NHL'],
        ]);
    // Only the scoreboards are read, one per league.
    Http::assertSentCount(count(League::all()));

    // The page of a sport asks only for its leagues.
    $this->getJson('/analysis/export/leagues?day=2026-12-06&category=soccer')
        ->assertOk()
        ->assertJsonPath('leagues.*.sport', ['soccer/eng.1'])
        ->assertJsonPath('failed', []);

    $this->getJson('/analysis/export/leagues?day=tomorrow')->assertUnprocessable();
    $this->getJson('/analysis/export/leagues?category=chess')->assertUnprocessable();
});

it('renders the export page', function () {
    $this->get('/analysis/export')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analysis/export')
            ->where('today', '2026-12-06'));
});
