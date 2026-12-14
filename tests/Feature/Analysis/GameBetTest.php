<?php

use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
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
        ->assertExactJson(['bet' => [
            'ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF',
            'side' => 'yes',
            'group' => 'Winner',
            'title' => 'Buffalo wins',
            'price' => 70.5,
            'url' => 'https://kalshi.com/markets/kxnflgame/kxnflgame-26dec06miabuf',
        ]]);

    expect(GameMark::query()->count())->toBe(1);
    $this->getJson('/analysis/games?sport=football/nfl&day=2026-12-06')
        ->assertJsonPath('games.0.marked', true)
        ->assertJsonPath('games.0.bet.title', 'Buffalo wins');

    // Everyone sees the bet on the Favorites page; "bet" is only the viewer's own.
    $luis = User::factory()->admin()->create(['name' => 'Luis']);
    $this->actingAs($luis)->getJson('/analysis/favorites/games?day=2026-12-06')
        ->assertJsonPath('leagues.0.games.0.favorited_by.0.bet.title', 'Buffalo wins')
        ->assertJsonPath('leagues.0.games.0.bet', null);

    // Another user cannot remove it; the owner keeps the star.
    $this->deleteJson('/analysis/bets', BET_GAME)->assertOk();
    expect(GameMark::query()->sole()->bet_title)->toBe('Buffalo wins');
    $this->actingAs($this->ana)->deleteJson('/analysis/bets', BET_GAME)->assertOk()->assertExactJson(['bet' => null]);
    expect(GameMark::query()->sole()->bet())->toBeNull();
});

it('keeps the bet when the game is starred again', function () {
    GameMark::query()->create(['user_id' => $this->ana->id, 'bet_ticker' => 'KXNFLGAME-26DEC06MIABUF-BUF', 'bet_side' => 'yes'] + BET_GAME);

    $this->actingAs($this->ana)->postJson('/analysis/marks', BET_GAME)->assertOk();

    expect(GameMark::query()->sole()->bet_side)->toBe('yes');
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
