<?php

use App\Models\GameMark;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

const STRONG = 'N3w-Passw0rd!x';

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Ana Admin', 'email' => 'ana@example.com']);
});

it('keeps the user pages away from guests and non-admins', function () {
    $other = User::factory()->create();

    $this->get('/admin/users')->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get('/admin/users')->assertForbidden();
    $this->post('/admin/users', [])->assertForbidden();
    $this->put("/admin/users/{$other->id}", [])->assertForbidden();
    $this->put("/admin/users/{$other->id}/password", [])->assertForbidden();
    $this->delete("/admin/users/{$other->id}")->assertForbidden();
});

it('lists every user with role, verification and two-factor state', function () {
    $bob = User::factory()->unverified()->create([
        'name' => 'Bob User',
        'email' => 'bob@example.com',
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users')
            ->has('users', 2)
            ->where('users.0', [
                'id' => $this->admin->id,
                'name' => 'Ana Admin',
                'email' => 'ana@example.com',
                'is_admin' => true,
                'verified' => true,
                'two_factor' => false,
                'created_at' => $this->admin->created_at->toIso8601String(),
                'is_self' => true,
            ])
            ->where('users.1.id', $bob->id)
            ->where('users.1.is_admin', false)
            ->where('users.1.verified', false)
            ->where('users.1.two_factor', true)
            ->where('users.1.is_self', false)
            ->where('auth.isAdmin', true));
});

it('creates a verified admin', function () {
    $this->actingAs($this->admin)
        ->post('/admin/users', [
            'name' => 'Carla',
            'email' => 'carla@example.com',
            'password' => STRONG,
            'password_confirmation' => STRONG,
            'is_admin' => '1',
            'verified' => '1',
        ])
        ->assertRedirect('/admin/users')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'User created.']);

    $carla = User::query()->where('email', 'carla@example.com')->sole();
    expect($carla->is_admin)->toBeTrue()
        ->and($carla->email_verified_at)->not->toBeNull()
        ->and(Hash::check(STRONG, $carla->password))->toBeTrue();
});

it('creates a plain unverified user when the boxes are left empty', function () {
    $this->actingAs($this->admin)
        ->post('/admin/users', [
            'name' => 'Dan',
            'email' => 'dan@example.com',
            'password' => STRONG,
            'password_confirmation' => STRONG,
        ])
        ->assertRedirect('/admin/users');

    $dan = User::query()->where('email', 'dan@example.com')->sole();
    expect($dan->is_admin)->toBeFalse()->and($dan->email_verified_at)->toBeNull();
});

it('validates a new user', function () {
    $this->actingAs($this->admin)
        ->from('/admin/users')
        ->post('/admin/users', [
            'name' => '',
            'email' => 'ana@example.com',
            'password' => STRONG,
            'password_confirmation' => 'different',
            'is_admin' => 'maybe',
        ])
        ->assertRedirect('/admin/users')
        ->assertSessionHasErrors(['name', 'email', 'password', 'is_admin']);

    expect(User::query()->count())->toBe(1);
});

it('edits a user and keeps the first verification date', function () {
    $verifiedAt = now()->subMonth()->startOfSecond();
    $bob = User::factory()->create(['email_verified_at' => $verifiedAt]);

    $this->actingAs($this->admin)
        ->put("/admin/users/{$bob->id}", [
            'name' => 'Bob Renamed',
            'email' => 'bob.new@example.com',
            'is_admin' => '1',
            'verified' => '1',
        ])
        ->assertRedirect('/admin/users')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'User updated.']);

    $bob->refresh();
    expect($bob->name)->toBe('Bob Renamed')
        ->and($bob->email)->toBe('bob.new@example.com')
        ->and($bob->is_admin)->toBeTrue()
        ->and($bob->email_verified_at->equalTo($verifiedAt))->toBeTrue();
});

it('verifies and unverifies a user', function () {
    $bob = User::factory()->unverified()->create();
    $this->actingAs($this->admin);

    $this->put("/admin/users/{$bob->id}", ['name' => $bob->name, 'email' => $bob->email, 'verified' => '1']);
    expect($bob->refresh()->email_verified_at)->not->toBeNull();

    $this->put("/admin/users/{$bob->id}", ['name' => $bob->name, 'email' => $bob->email]);
    expect($bob->refresh()->email_verified_at)->toBeNull()->and($bob->is_admin)->toBeFalse();
});

it('lets a user keep their own email but not take another one', function () {
    $bob = User::factory()->create(['email' => 'bob@example.com']);
    $this->actingAs($this->admin);

    $this->put("/admin/users/{$bob->id}", ['name' => 'Bob', 'email' => 'bob@example.com'])
        ->assertSessionHasNoErrors();
    $this->put("/admin/users/{$bob->id}", ['name' => 'Bob', 'email' => 'ana@example.com'])
        ->assertSessionHasErrors('email');
});

it('does not let an admin remove their own admin role', function () {
    $this->actingAs($this->admin)
        ->from('/admin/users')
        ->put("/admin/users/{$this->admin->id}", ['name' => 'Ana', 'email' => 'ana@example.com', 'verified' => '1'])
        ->assertSessionHasErrors(['is_admin' => 'You cannot remove your own admin role.']);

    expect($this->admin->refresh()->is_admin)->toBeTrue();

    $this->put("/admin/users/{$this->admin->id}", ['name' => 'Ana', 'email' => 'ana@example.com', 'is_admin' => '1', 'verified' => '1'])
        ->assertSessionHasNoErrors();
    expect($this->admin->refresh()->name)->toBe('Ana');
});

it('resets a password and signs the user out of database sessions', function () {
    config(['session.driver' => 'database']);
    $bob = User::factory()->create(['remember_token' => 'old-token']);
    DB::table('sessions')->insert([
        ['id' => 'bob-1', 'user_id' => $bob->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'ana-1', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->actingAs($this->admin)
        ->put("/admin/users/{$bob->id}/password", ['password' => STRONG, 'password_confirmation' => STRONG])
        ->assertRedirect('/admin/users')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Password reset.']);

    $bob->refresh();
    expect(Hash::check(STRONG, $bob->password))->toBeTrue()
        ->and($bob->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->where('user_id', $bob->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $this->admin->id)->exists())->toBeTrue();
});

it('resets the admin own password without touching their sessions', function () {
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'ana-1', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)
        ->put("/admin/users/{$this->admin->id}/password", ['password' => STRONG, 'password_confirmation' => STRONG])
        ->assertRedirect('/admin/users');

    expect(Hash::check(STRONG, $this->admin->refresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'ana-1')->exists())->toBeTrue();
});

it('resets a password with cookie sessions', function () {
    $bob = User::factory()->create();

    $this->actingAs($this->admin)
        ->put("/admin/users/{$bob->id}/password", ['password' => STRONG, 'password_confirmation' => STRONG])
        ->assertRedirect('/admin/users');

    expect(Hash::check(STRONG, $bob->refresh()->password))->toBeTrue();
});

it('validates a password reset', function () {
    $bob = User::factory()->create();

    $this->actingAs($this->admin)
        ->put("/admin/users/{$bob->id}/password", ['password' => STRONG, 'password_confirmation' => 'nope'])
        ->assertSessionHasErrors('password');
});

it('deletes a user with their marks', function () {
    $bob = User::factory()->create();
    GameMark::query()->create(['user_id' => $bob->id, 'sport' => 'football/nfl', 'espn_id' => '401']);

    $this->actingAs($this->admin)
        ->delete("/admin/users/{$bob->id}")
        ->assertRedirect('/admin/users')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'User deleted.']);

    expect(User::query()->whereKey($bob->id)->exists())->toBeFalse()
        ->and(GameMark::query()->count())->toBe(0);
});

it('does not let an admin delete their own account here', function () {
    $this->actingAs($this->admin)
        ->delete("/admin/users/{$this->admin->id}")
        ->assertRedirect('/admin/users')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'You cannot delete your own account here.']);

    expect(User::query()->whereKey($this->admin->id)->exists())->toBeTrue();
});

it('answers 404 for a user that does not exist', function () {
    $this->actingAs($this->admin)->delete('/admin/users/999')->assertNotFound();
});
