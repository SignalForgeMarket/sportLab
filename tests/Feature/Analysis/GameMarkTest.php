<?php

use App\Models\GameMark;
use App\Models\User;

it('marks and unmarks a game for the signed-in admin only', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    GameMark::query()->create(['user_id' => $other->id, 'sport' => 'football/nfl', 'espn_id' => '401']);

    $this->actingAs($admin)
        ->postJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '401', 'day' => '2026-12-06'])
        ->assertOk()
        ->assertExactJson(['marked' => true]);
    // Marking twice keeps one row.
    $this->postJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '401', 'day' => '2026-12-06'])->assertOk();

    expect($admin->gameMarks()->pluck('day', 'espn_id')->all())->toBe(['401' => '2026-12-06'])
        ->and(GameMark::query()->count())->toBe(2)
        ->and($admin->gameMarks()->first()->user->is($admin))->toBeTrue();

    $this->deleteJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '401'])
        ->assertOk()
        ->assertExactJson(['marked' => false]);

    expect($admin->gameMarks()->count())->toBe(0)
        ->and($other->gameMarks()->count())->toBe(1);
});

it('validates a mark', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->postJson('/analysis/marks', [])->assertUnprocessable()->assertJsonValidationErrors(['sport', 'espn_id']);
    $this->postJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '40a'])->assertUnprocessable()->assertJsonValidationErrors('espn_id');
    $this->postJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '401'])->assertUnprocessable()->assertJsonValidationErrors('day');
    $this->postJson('/analysis/marks', ['sport' => 'curling/world', 'espn_id' => '1'])->assertStatus(400);
    $this->deleteJson('/analysis/marks', ['sport' => 'curling/world', 'espn_id' => '1'])->assertStatus(400);

    expect(GameMark::query()->count())->toBe(0);
});
