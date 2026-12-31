<?php

use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Feature\Analysis\EspnFixtures as F;

const KALSHI = 'https://api.elections.kalshi.com/trade-api/v2';
const BET_GAME = ['sport' => 'football/nfl', 'espn_id' => '401', 'day' => '2026-12-06'];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00', 'America/New_York'));
    $this->ana = User::factory()->admin()->create(['name' => 'Ana']);
});

/** @return array<string, mixed> */
function market(string $ticker, string $title, string $yes = '0.6000', string $no = '0.4100', string $status = 'active'): array
{
    return ['ticker' => $ticker, 'title' => $title, 'yes_sub_title' => $title, 'yes_ask_dollars' => $yes, 'no_ask_dollars' => $no, 'status' => $status];
}

/** Miami at Buffalo on ESPN, and what Kalshi answers. */
function fakeKalshi(array $extra = [], string $key = '26DEC06MIABUF'): void
{
    Http::fake($extra + [
        F::SITE.'/football/nfl/scoreboard*' => Http::response(F::scoreboard([
            F::event('401', '2026-12-06T18:00Z', F::competitor('1', 'BUF', 'home'), F::competitor('2', 'MIA', 'away')),
        ])),
        KALSHI.'/events?series_ticker=*' => Http::response(['cursor' => '', 'events' => [
            ['event_ticker' => "KXNFLGAME-{$key}", 'title' => 'Miami vs Buffalo'],
        ]]),
        KALSHI.'/milestones*' => Http::response(['milestones' => [[
            'start_date' => '2026-12-06T18:00:00Z',
            'related_event_tickers' => ["KXNFLTOTALPRECISE-{$key}", "KXNFLTD-{$key}", "KXNFLSPREAD-{$key}", "KXNFLGAME-{$key}", 'KXNFLGAME-26DEC06NENYJ'],
        ]]]),
        KALSHI.'/events?tickers=*' => Http::response(['events' => [
            ['event_ticker' => "KXNFLTOTALPRECISE-{$key}", 'title' => 'Miami vs Buffalo: Total Points', 'markets' => [market("KXNFLTOTALPRECISE-{$key}-41", 'Over 40.5')]],
            ['event_ticker' => "KXNFLTD-{$key}", 'title' => 'Miami vs Buffalo: Touchdowns', 'markets' => [market("KXNFLTD-{$key}-BUFJALLEN17-1", 'Josh Allen: 1+')]],
            ['event_ticker' => "KXNFLSPREAD-{$key}", 'title' => 'Miami vs Buffalo: Spread', 'markets' => [
                market("KXNFLSPREAD-{$key}-BUF4", 'Buffalo wins by over 3.5 points', '0.5200', '1.0000'),
                market("KXNFLSPREAD-{$key}-BUF7", 'Closed', status: 'finalized'),
            ]],
            ['event_ticker' => "KXNFLGAME-{$key}", 'title' => 'Miami vs Buffalo', 'markets' => [
                market("KXNFLGAME-{$key}-MIA", 'Miami wins', '0.3000', '0.7100'),
                market("KXNFLGAME-{$key}-BUF", 'Buffalo wins', '0.7050', '0.3000'),
            ]],
        ]]),
        '*' => Http::response('x', 404),
    ]);
}

it('lists every open bet of the game, the winner first', function () {
    fakeKalshi();

    $response = $this->actingAs($this->ana)->getJson('/analysis/bets?'.http_build_query(BET_GAME))->assertOk();

    expect($response->json('status'))->toBe('ok')
        ->and($response->json('partial'))->toBeFalse()
        ->and($response->json('url'))->toBe('https://kalshi.com/markets/kxnflgame/kxnflgame-26dec06miabuf')
        ->and($response->json('groups.*.title'))->toBe(['Winner', 'Spread', 'Touchdowns', 'Total Points (Every line)'])
        ->and($response->json('groups.0.bets.*.team'))->toBe(['away', 'home'])
        ->and($response->json('groups.0.bets.1.yes'))->toBe(70.5)
        // Only open bets, and no price when nobody offers the side.
        ->and($response->json('groups.1.bets'))->toHaveCount(1)
        ->and($response->json('groups.1.bets.0.no'))->toBeNull()
        ->and($response->json('groups.2.bets.0.team'))->toBe('home')
        ->and($response->json('groups.3.bets.0.team'))->toBeNull();

    // The events of other games are never read.
    Http::assertNotSent(fn ($request) => str_contains(urldecode($request->url()), 'NENYJ'));
});

it('keeps the chosen bet with the favorite, with the text and price of Kalshi', function () {
    fakeKalshi();
    $this->actingAs($this->ana);

    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF', 'side' => 'yes', 'bet_price' => 1])
        ->assertOk()
        ->assertExactJson(['bets' => [[
            'ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF',
            'side' => 'yes',
            'group' => 'Winner',
            'title' => 'Buffalo wins',
            'price' => 70.5,
            'url' => 'https://kalshi.com/markets/kxnflgame/kxnflgame-26dec06miabuf',
        ]]]);

    expect(GameMark::query()->count())->toBe(1);
    $this->getJson('/analysis/games?sport=football/nfl&day=2026-12-06')
        ->assertJsonPath('games.0.marked', true)
        ->assertJsonPath('games.0.bets.0.title', 'Buffalo wins');

    // Everyone sees the bets on the Favorites page; "bets" is only the viewer's own.
    $luis = User::factory()->admin()->create(['name' => 'Luis']);
    $this->actingAs($luis)->getJson('/analysis/favorites/games?day=2026-12-06')
        ->assertJsonPath('leagues.0.games.0.favorited_by.0.bets.0.title', 'Buffalo wins')
        ->assertJsonPath('leagues.0.games.0.bets', []);

    // Another user cannot remove it; the owner keeps the star.
    $this->deleteJson('/analysis/bets', BET_GAME)->assertOk();
    expect(GameMark::query()->sole()->bets())->toHaveCount(1);
    $this->actingAs($this->ana)->deleteJson('/analysis/bets', BET_GAME)->assertOk()->assertExactJson(['bets' => []]);
    expect(GameMark::query()->sole()->bets)->toBeNull();
});

it('keeps several bets in the same game', function () {
    fakeKalshi();
    $this->actingAs($this->ana);
    $winner = 'KXNFLGAME-26DEC06MIABUF-BUF';
    $spread = 'KXNFLSPREAD-26DEC06MIABUF-BUF4';
    $total = 'KXNFLTOTALPRECISE-26DEC06MIABUF-41';

    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => $winner, 'side' => 'yes'])->assertOk();
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => $spread, 'side' => 'yes'])->assertOk();
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => $total, 'side' => 'no'])
        ->assertOk()
        ->assertJsonPath('bets.*.ticker', [$winner, $spread, $total])
        ->assertJsonPath('bets.2.price', 41);

    // The other side of a market replaces its bet, in the same place.
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => $winner, 'side' => 'no'])
        ->assertJsonPath('bets.*.ticker', [$winner, $spread, $total])
        ->assertJsonPath('bets.0.side', 'no')
        ->assertJsonPath('bets.0.price', 30);

    expect(GameMark::query()->count())->toBe(1);
    $this->getJson('/analysis/favorites/games?day=2026-12-06')
        ->assertJsonPath('leagues.0.games.0.bets.*.ticker', [$winner, $spread, $total])
        ->assertJsonPath('leagues.0.games.0.favorited_by.0.bets.*.ticker', [$winner, $spread, $total]);

    // One bet is removed by its ticker; the others stay.
    $this->deleteJson('/analysis/bets', BET_GAME + ['ticker' => $spread])
        ->assertOk()
        ->assertJsonPath('bets.*.ticker', [$winner, $total]);
    $this->deleteJson('/analysis/bets', BET_GAME)->assertExactJson(['bets' => []]);
    expect(GameMark::query()->sole()->bets)->toBeNull();
});

it('keeps the bets when the game is starred again', function () {
    GameMark::query()->create(['user_id' => $this->ana->id, 'bets' => [['ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF', 'side' => 'yes']]] + BET_GAME);

    $this->actingAs($this->ana)->postJson('/analysis/marks', BET_GAME)->assertOk();

    expect(GameMark::query()->sole()->bets()[0]['side'])->toBe('yes');
});

it('refuses a bet that is not open in this game', function () {
    fakeKalshi();
    $this->actingAs($this->ana);

    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => 'KXNFLGAME-26DEC06NENYJ-NE', 'side' => 'yes'])->assertUnprocessable();
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => 'KXNFLSPREAD-26DEC06MIABUF-BUF7', 'side' => 'yes'])->assertUnprocessable();
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF', 'side' => 'maybe'])->assertJsonValidationErrors('side');
    $this->getJson('/analysis/bets?'.http_build_query(['espn_id' => '999'] + BET_GAME))->assertNotFound();

    expect(GameMark::query()->count())->toBe(0);
});

it('does not take the game of the next day when the start is another', function () {
    fakeKalshi([
        KALSHI.'/milestones*' => Http::response(['milestones' => [['start_date' => '2026-12-07T18:00:00Z', 'related_event_tickers' => []]]]),
    ], '26DEC07MIABUF');

    $this->actingAs($this->ana)->getJson('/analysis/bets?'.http_build_query(BET_GAME))->assertJsonPath('status', 'not_listed');
});

it('tells a failed read from a game without bets', function () {
    fakeKalshi([KALSHI.'/events?series_ticker=*' => Http::response('x', 500)]);

    $this->actingAs($this->ana)->getJson('/analysis/bets?'.http_build_query(BET_GAME))
        ->assertOk()
        ->assertJsonPath('status', 'unavailable')
        ->assertJsonPath('groups', []);
    $this->postJson('/analysis/bets', BET_GAME + ['ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF', 'side' => 'yes'])->assertStatus(503);
});

it('is for administrators only', function () {
    $this->getJson('/analysis/bets?'.http_build_query(BET_GAME))->assertUnauthorized();
    $this->actingAs(User::factory()->create());
    $this->getJson('/analysis/bets?'.http_build_query(BET_GAME))->assertForbidden();
    $this->postJson('/analysis/bets', BET_GAME)->assertForbidden();
    $this->deleteJson('/analysis/bets', BET_GAME)->assertForbidden();
});

it('puts the main prices of each game in the export', function () {
    $key = '26DEC06MIABUF';
    fakeKalshi([KALSHI.'/events?tickers=*' => Http::response(['events' => [
        ['event_ticker' => "KXNFLSPREAD-{$key}", 'title' => 'Miami vs Buffalo: Spread', 'markets' => [
            market("KXNFLSPREAD-{$key}-BUF4", 'Buffalo wins by over 3.5 points', '0.5200', '0.5000') + ['volume_fp' => '120.50'],
            market("KXNFLSPREAD-{$key}-BUF28", 'Buffalo wins by over 27.5 points', '0.0600', '0.9500'),
        ]],
        ['event_ticker' => "KXNFLGAME-{$key}", 'title' => 'Miami vs Buffalo', 'markets' => [
            market("KXNFLGAME-{$key}-MIA", 'Miami', '0.0500', '1.0000'),
            market("KXNFLGAME-{$key}-BUF", 'Buffalo', '0.9600', '0.0500'),
        ]],
    ]])]);

    $market = $this->actingAs($this->ana)
        ->getJson('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')
        ->assertOk()
        ->json('leagues.0.games.0.market');

    expect($market['status'])->toBe('ok')
        ->and($market['partial'])->toBeFalse()
        ->and($market['as_of'])->toStartWith('2026-12-06')
        ->and(array_column($market['groups'], 'title'))->toBe(['Winner', 'Spread'])
        // The winner is always there; a missing offer is null, not zero.
        ->and($market['groups'][0]['bets'])->toHaveCount(2)
        ->and($market['groups'][0]['bets'][0]['no'])->toBeNull()
        ->and($market['groups'][0]['bets'][0]['implied_pct'])->toBeNull()
        // The line that is almost decided is left out.
        ->and($market['groups'][1]['bets'])->toHaveCount(1)
        ->and($market['groups'][1]['bets'][0])->toEqual([
            'ticker' => "KXNFLSPREAD-{$key}-BUF4",
            'bet' => 'Buffalo wins by over 3.5 points',
            'team' => 'home',
            'yes' => ['price' => 52, 'odds' => 1.92, 'break_even_pct' => 53.75],
            'no' => ['price' => 50, 'odds' => 2, 'break_even_pct' => 51.75],
            'implied_pct' => 51,
            'volume' => 120.5,
        ]);
});

it('asks for every market of the teams in the export, and no player market', function () {
    fakeKalshi();

    $this->actingAs($this->ana)->getJson('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')->assertOk();

    $asked = Http::recorded(fn ($request) => str_contains($request->url(), 'events?tickers='))
        ->flatMap(fn (array $pair) => explode(',', $pair[0]['tickers']))
        ->map(fn (string $ticker) => explode('-', $ticker)[0]);
    expect($asked)->toContain('KXNFLGAME', 'KXNFL2HTOTAL', 'KXNFL4QSPREAD', 'KXNFLWINMARGIN')
        ->not->toContain('KXNFLTD')
        ->not->toContain('KXNFL1P');
});

it('waits as long as Kalshi asks when it limits the reads', function () {
    Sleep::fake();
    $limited = Http::response(['error' => ['code' => 'too_many_requests']], 429, ['x-ratelimit-reset' => '2.5']);
    fakeKalshi([KALSHI.'/events?series_ticker=*' => Http::sequence([$limited, $limited, $limited, $limited])
        ->push(['cursor' => '', 'events' => [['event_ticker' => 'KXNFLGAME-26DEC06MIABUF', 'title' => 'Miami vs Buffalo']]])]);

    $this->actingAs($this->ana)->getJson('/analysis/bets?'.http_build_query(BET_GAME))->assertJsonPath('status', 'ok');

    Sleep::assertSleptTimes(4);
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalMilliseconds === 2500, 4);
});

it('exports the games without prices when Kalshi does not answer', function (string $read) {
    fakeKalshi([KALSHI.$read => Http::response('x', 500)]);

    $this->actingAs($this->ana)
        ->getJson('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')
        ->assertOk()
        ->assertJsonPath('games_count', 1)
        ->assertJsonPath('leagues.0.games.0.market.status', 'unavailable')
        ->assertJsonPath('leagues.0.games.0.market.groups', []);
})->with([
    'no list of games' => '/events?series_ticker=*',
    'no prices' => '/events?tickers=*',
]);

it('does not export the prices of the game of another day', function () {
    fakeKalshi([
        KALSHI.'/milestones*' => Http::response(['milestones' => [['start_date' => '2026-12-07T18:00:00Z', 'related_event_tickers' => []]]]),
    ], '26DEC07MIABUF');

    $this->actingAs($this->ana)
        ->getJson('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')
        ->assertJsonPath('leagues.0.games.0.market.status', 'not_listed');
});

it('matches a game by the names in the export when the codes differ', function () {
    $home = F::competitor('1', 'BUF', 'home');
    $away = F::competitor('2', 'MIA', 'away');
    $home['team']['location'] = 'Buffalo';
    $away['team']['location'] = 'Miami';
    fakeKalshi([
        F::SITE.'/football/nfl/scoreboard*' => Http::response(F::scoreboard([F::event('401', '2026-12-06T18:00Z', $home, $away)])),
        KALSHI.'/events?tickers=*' => Http::response(['events' => [
            ['event_ticker' => 'KXNFLGAME-26DEC06XXXYYY', 'title' => 'Miami vs Buffalo', 'markets' => [
                market('KXNFLGAME-26DEC06XXXYYY-XXX', 'Miami', '0.3000', '0.7100'),
                market('KXNFLGAME-26DEC06XXXYYY-YYY', 'Buffalo', '0.7000', '0.3100'),
            ]],
        ]]),
    ], '26DEC06XXXYYY');

    $market = $this->actingAs($this->ana)
        ->getJson('/analysis/export/download?day=2026-12-06&sports[]=football/nfl')
        ->json('leagues.0.games.0.market');

    expect($market['status'])->toBe('ok')
        ->and(array_column($market['groups'][0]['bets'], 'team'))->toBe(['away', 'home']);
});
