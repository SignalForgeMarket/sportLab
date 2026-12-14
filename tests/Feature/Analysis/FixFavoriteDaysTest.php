<?php

use App\Models\GameMark;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Analysis\EspnFixtures as F;

beforeEach(function () {
    $user = User::factory()->admin()->create();
    $this->mark = fn (string $sport, string $id, ?string $day) => GameMark::query()
        ->create(['user_id' => $user->id, 'sport' => $sport, 'espn_id' => $id, 'day' => $day]);
    $summary = fn (string $date) => Http::response(['header' => ['competitions' => [['date' => $date]]]]);
    $url = F::SITE.'/football/college-football/summary?event=';
    Http::fake([
        $url.'901' => $summary('2026-12-16T02:00Z'),
        $url.'902' => $summary('2026-12-18T16:00Z'),
        $url.'903' => $summary('2026-12-19T17:00Z'),
        '*' => Http::response('x', 500),
    ]);
});

it('corrects only the college football favorites with a wrong day', function () {
    $wrong = ($this->mark)('football/college-football', '901', '2026-12-14');
    $empty = ($this->mark)('football/college-football', '902', null);
    $right = ($this->mark)('football/college-football', '903', '2026-12-19');
    $nfl = ($this->mark)('football/nfl', '401', '2026-12-13');

    $this->artisan('analysis:fix-favorite-days')
        ->expectsOutput('Game 901: 2026-12-14 -> 2026-12-15')
        ->expectsOutput('Game 902: no day -> 2026-12-18')
        ->expectsOutput('3 favorites read, 2 corrected, 0 without a date.')
        ->assertSuccessful();

    expect($wrong->refresh()->day)->toBe('2026-12-15')
        ->and($empty->refresh()->day)->toBe('2026-12-18')
        ->and($right->refresh()->day)->toBe('2026-12-19')
        ->and($nfl->refresh()->day)->toBe('2026-12-13');
    Http::assertSentCount(3);
});

it('changes nothing in a dry run', function () {
    $wrong = ($this->mark)('football/college-football', '901', '2026-12-14');

    $this->artisan('analysis:fix-favorite-days --dry-run')
        ->expectsOutput('1 favorites read, 1 to correct, 0 without a date.')
        ->assertSuccessful();

    expect($wrong->refresh()->day)->toBe('2026-12-14');
});

it('leaves a favorite whose game cannot be read', function () {
    $lost = ($this->mark)('football/college-football', '999', '2026-12-14');

    $this->artisan('analysis:fix-favorite-days')
        ->expectsOutput('1 favorites read, 0 corrected, 1 without a date.')
        ->assertFailed();

    expect($lost->refresh()->day)->toBe('2026-12-14');
});
