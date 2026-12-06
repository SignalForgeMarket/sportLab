<?php

use App\Analysis\League;
use App\Jobs\SyncLeagueHistory;
use App\Models\Game;
use App\Models\TeamRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Analysis\EspnFixtures as F;

beforeEach(function () {
    // One short NHL season: three days of history.
    $this->travelTo(CarbonImmutable::parse('2026-10-03 12:00', 'America/New_York'));
    config(['analysis.leagues.hockey/nhl.history_seasons' => 1]);
});

function fakeNhlHistory(): void
{
    Http::fake([
        F::SITE.'/hockey/nhl/scoreboard?dates=20261002&limit=100' => Http::response(F::scoreboard([
            F::event('511', '2026-10-02T23:00Z',
                F::competitor('10', 'BOS', 'home', 1),
                F::competitor('11', 'TOR', 'away', 4),
                completed: true),
        ])),
        F::SITE.'/hockey/nhl/scoreboard*' => Http::response(['events' => []]),
    ]);
}

it('queues one sync per league from the command', function () {
    Queue::fake();

    $this->artisan('analysis:sync')
        ->expectsOutput('football/nfl: queued')
        ->expectsOutput('soccer/eng.1: queued')
        ->assertSuccessful();

    Queue::assertPushed(SyncLeagueHistory::class, count(League::all()));
    Queue::assertPushed(SyncLeagueHistory::class, fn (SyncLeagueHistory $job) => $job->sport === 'hockey/nhl');
});

it('queues only the leagues asked for', function () {
    Queue::fake();

    $this->artisan('analysis:sync', ['sport' => ['hockey/nhl', 'soccer/eng.1']])
        ->expectsOutput('hockey/nhl: queued')
        ->expectsOutput('soccer/eng.1: queued')
        ->assertSuccessful();

    Queue::assertPushed(SyncLeagueHistory::class, 2);
});

it('syncs a league right away with --now', function () {
    fakeNhlHistory();

    $this->artisan('analysis:sync', ['sport' => ['hockey/nhl'], '--now' => true])
        ->expectsOutput('hockey/nhl: 3 pages, 1 games, 2 teams')
        ->assertSuccessful();

    expect(Game::query()->where('sport', 'hockey/nhl')->sole()->espn_id)->toBe('511')
        ->and(TeamRating::query()->where('team_id', '11')->sole()->rank)->toBe(1);
});

it('fails on an unknown league', function () {
    Queue::fake();

    $this->artisan('analysis:sync', ['sport' => ['hockey/nhl', 'curling/world']])
        ->expectsOutput('Unknown league: curling/world')
        ->assertFailed();

    Queue::assertNothingPushed();
});

it('runs the job for one league and logs the result', function () {
    fakeNhlHistory();
    Log::spy();

    SyncLeagueHistory::dispatch('hockey/nhl');

    expect(Game::query()->where('sport', 'hockey/nhl')->count())->toBe(1);
    Log::shouldHaveReceived('info')->with('Analysis history synced', [
        'sport' => 'hockey/nhl', 'periods' => 3, 'games' => 1, 'teams' => 2,
    ]);
});

it('ignores a job for an unknown league', function () {
    Http::fake();

    SyncLeagueHistory::dispatch('curling/world');

    Http::assertNothingSent();
    expect(TeamRating::query()->count())->toBe(0);
});

it('queues one job per league at a time', function () {
    Queue::fake();

    SyncLeagueHistory::dispatch('hockey/nhl');
    SyncLeagueHistory::dispatch('hockey/nhl');
    SyncLeagueHistory::dispatch('soccer/eng.1');

    Queue::assertPushed(SyncLeagueHistory::class, 2);
    $job = new SyncLeagueHistory('hockey/nhl');
    expect($job->uniqueId())->toBe('hockey/nhl')
        ->and($job->uniqueFor)->toBe(3600)
        ->and($job->tries)->toBe(2)
        ->and($job->timeout)->toBe(1800);
});

it('schedules the history sync of every league every two hours', function () {
    Queue::fake();
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => $e->description === 'analysis-history-sync');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('0 */2 * * *')
        ->and($event->withoutOverlapping)->toBeTrue();

    $event->run(app());

    Queue::assertPushed(SyncLeagueHistory::class, count(League::all()));
});

it('gives and removes the admin role', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);

    $this->artisan('analysis:admin', ['email' => 'ada@example.com'])
        ->expectsOutput('ada@example.com is now an admin.')
        ->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeTrue();

    $this->artisan('analysis:admin', ['email' => 'ada@example.com', '--revoke' => true])
        ->expectsOutput('ada@example.com is no longer an admin.')
        ->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeFalse();
});

it('fails to make an admin of an unknown email', function () {
    $this->artisan('analysis:admin', ['email' => 'nobody@example.com'])
        ->expectsOutput('No user has this email.')
        ->assertFailed();
});
