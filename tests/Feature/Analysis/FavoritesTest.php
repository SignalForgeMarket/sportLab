<?php

use App\Analysis\AnalysisCenter;
use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Analysis\EspnFixtures as F;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00', 'America/New_York'));
    $this->ana = User::factory()->admin()->create(['name' => 'Ana']);
    $this->luis = User::factory()->admin()->create(['name' => 'Luis']);
});

function favorite(User $user, string $sport, string $espnId, ?string $day): GameMark
{
    return GameMark::query()->create(['user_id' => $user->id, 'sport' => $sport, 'espn_id' => $espnId, 'day' => $day]);
}

/** Two NFL games and one NBA game on 2026-12-06; every other read fails. */
function fakeFavoriteDay(): void
{
    Http::fake([
        F::SITE.'/football/nfl/scoreboard*' => Http::response(F::scoreboard([
            F::event('401', '2026-12-06T18:00Z', F::competitor('1', 'BUF', 'home'), F::competitor('2', 'MIA', 'away')),
            F::event('402', '2026-12-06T21:25Z', F::competitor('3', 'NE', 'home'), F::competitor('4', 'NYJ', 'away')),
        ])),
        F::SITE.'/basketball/nba/scoreboard*' => Http::response(F::scoreboard([
            F::event('501', '2026-12-07T00:00Z', F::competitor('1', 'BOS', 'home'), F::competitor('2', 'NY', 'away')),
        ])),
        '*' => Http::response('x', 500),
    ]);
}

it('renders the Favorites page', function () {
    $this->actingAs($this->ana)
        ->get('/analysis/favorites')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('analysis/favorites')->where('today', '2026-12-06'));
});

it('shows every user the favorites of all the users, with who starred each game', function () {
    fakeFavoriteDay();
    favorite($this->ana, 'basketball/nba', '501', '2026-12-06');
    favorite($this->ana, 'football/nfl', '401', '2026-12-06');
    favorite($this->luis, 'football/nfl', '401', '2026-12-06');

    $response = $this->actingAs($this->luis)->getJson('/analysis/favorites/games')->assertOk();

    expect($response->json('date'))->toBe('2026-12-06')
        ->and($response->json('unavailable'))->toBe(0)
        // Menu order, and only the starred games of each league.
        ->and($response->json('leagues.*.sport'))->toBe(['football/nfl', 'basketball/nba'])
        ->and($response->json('leagues.0.games.*.espn_id'))->toBe(['401'])
        ->and($response->json('leagues.0.games.0.marked'))->toBeTrue()
        // Names only: no email leaves the server.
        ->and($response->json('leagues.0.games.0.favorited_by'))->toBe([
            ['id' => $this->ana->id, 'name' => 'Ana', 'bet' => null],
            ['id' => $this->luis->id, 'name' => 'Luis', 'bet' => null],
        ])
        ->and($response->json('leagues.1.games.0.marked'))->toBeFalse()
        ->and($response->json('leagues.1.games.0.favorited_by.*.name'))->toBe(['Ana']);

    // The games nobody starred are not read one by one.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'event=402'));
});

it('lists today and the days ahead that have favorites', function () {
    fakeFavoriteDay();
    favorite($this->ana, 'football/nfl', '399', '2026-12-05');
    favorite($this->ana, 'football/nfl', '410', '2026-12-13');
    favorite($this->luis, 'football/nfl', '410', '2026-12-13');
    favorite($this->luis, 'football/nfl', '411', '2026-12-13');
    favorite($this->luis, 'football/nfl', '401', '2026-12-06');

    $this->actingAs($this->ana)
        ->getJson('/analysis/favorites/games?day=2026-12-10')
        ->assertOk()
        ->assertExactJson([
            'date' => '2026-12-10',
            'days' => [['day' => '2026-12-06', 'games' => 1], ['day' => '2026-12-13', 'games' => 2]],
            'leagues' => [],
            'unavailable' => 0,
        ]);
});

it('counts the favorites it cannot show', function () {
    fakeFavoriteDay();
    favorite($this->ana, 'football/nfl', '999', '2026-12-06'); // not on the scoreboard
    favorite($this->ana, 'hockey/nhl', '601', '2026-12-06'); // the read fails
    favorite($this->ana, 'basketball/nba', '501', '2026-12-06');

    $this->actingAs($this->ana)
        ->getJson('/analysis/favorites/games?day=2026-12-06')
        ->assertOk()
        ->assertJsonPath('leagues.*.sport', ['basketball/nba'])
        ->assertJsonPath('unavailable', 2);
});

it('keeps the page when one league throws', function () {
    favorite($this->ana, 'football/nfl', '401', '2026-12-06');
    $this->mock(AnalysisCenter::class)->shouldReceive('day')->once()->andThrow(new RuntimeException('boom'));

    $this->actingAs($this->ana)
        ->getJson('/analysis/favorites/games')
        ->assertOk()
        ->assertJsonPath('leagues', [])
        ->assertJsonPath('unavailable', 1);
});

it('validates the day', function () {
    $this->actingAs($this->ana)->getJson('/analysis/favorites/games?day=tomorrow')->assertUnprocessable()->assertJsonValidationErrors('day');
});

it('gives the day to an older mark when its day is listed', function () {
    fakeFavoriteDay();
    $old = favorite($this->luis, 'football/nfl', '401', null);
    $other = favorite($this->luis, 'football/nfl', '777', null);

    $this->actingAs($this->ana)->getJson('/analysis/games?sport=football/nfl&day=2026-12-06')->assertOk();

    expect($old->refresh()->day)->toBe('2026-12-06')
        ->and($other->refresh()->day)->toBeNull();
});

it('takes the day of older marks from the history in the migration', function () {
    $migration = require database_path('migrations/2026_12_13_000001_add_day_to_game_marks_table.php');
    $migration->down();
    expect(Schema::hasColumn('game_marks', 'day'))->toBeFalse();

    F::game('football/nfl', '301', 2026, '2026-11-29', '1', '2', 24, 20);
    foreach (['301', '302'] as $id) {
        DB::table('game_marks')->insert(['user_id' => $this->ana->id, 'sport' => 'football/nfl', 'espn_id' => $id]);
    }
    $migration->up();

    expect(GameMark::query()->orderBy('espn_id')->pluck('day')->all())->toBe(['2026-11-29', null]);
});
