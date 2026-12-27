<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects the home page and the dashboard to the Analysis Center', function () {
    $this->get('/')->assertRedirect('/analysis');
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect('/analysis');
});

it('sends a guest to the login page', function () {
    $this->get('/analysis')->assertRedirect(route('login'));
    $this->getJson('/analysis/games?sport=football/nfl')->assertUnauthorized();
});

it('sends an unverified admin to the verification notice', function () {
    $this->actingAs(User::factory()->admin()->unverified()->create())
        ->get('/analysis')
        ->assertRedirect(route('verification.notice'));
});

it('forbids every Analysis Center route to a user who is not an admin', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/analysis')->assertForbidden();
    $this->get('/analysis/soccer')->assertForbidden();
    $this->getJson('/analysis/games?sport=football/nfl')->assertForbidden();
    $this->getJson('/analysis/games/401?sport=football/nfl')->assertForbidden();
    $this->get('/analysis/favorites')->assertForbidden();
    $this->getJson('/analysis/favorites/games')->assertForbidden();
    $this->get('/analysis/export')->assertForbidden();
    $this->getJson('/analysis/export/leagues')->assertForbidden();
    $this->getJson('/analysis/export/download?sports[]=football/nfl')->assertForbidden();
    $this->postJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '1'])->assertForbidden();
    $this->deleteJson('/analysis/marks', ['sport' => 'football/nfl', 'espn_id' => '1'])->assertForbidden();
});

it('sends /analysis to the football page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/analysis')
        ->assertRedirect('/analysis/football');
});

it('gives each sport its own page with only its leagues', function (string $category, string $first, int $count) {
    $this->actingAs(User::factory()->admin()->create())
        ->get("/analysis/{$category}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analysis/index')
            ->where('category', $category)
            ->where('leagues.0.sport', $first)
            ->has('leagues', $count)
            ->where('leagues', fn ($leagues) => collect($leagues)->every(fn ($l) => $l['category'] === $category)));
})->with([
    'football' => ['football', 'football/nfl', 2],
    'basketball' => ['basketball', 'basketball/nba', 2],
    'hockey' => ['hockey', 'hockey/nhl', 1],
    'soccer' => ['soccer', 'soccer/eng.1', 35],
]);

it('has no page for an unknown sport', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/analysis/cricket')
        ->assertNotFound();
});

it('renders the sport page with the shared props', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 01:30', 'UTC')); // still Dec 5 in New York
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);

    $this->actingAs($admin)
        ->get('/analysis/football')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analysis/index')
            ->where('leagues.0.sport', 'football/nfl')
            ->where('today', '2026-12-05')
            ->where('leagues.0', ['sport' => 'football/nfl', 'label' => 'NFL', 'category' => 'football'])
            ->where('name', config('app.name'))
            ->where('auth.user.name', 'Ada Admin')
            ->where('auth.isAdmin', true)
            ->missing('auth.user.password')
            ->where('sidebarOpen', true));
});

it('reads the sidebar state from its cookie', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->withUnencryptedCookie('sidebar_state', 'false')
        ->get('/analysis/hockey')
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', false));
});

it('shares a guest auth state on the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('auth.user', null)
            ->where('auth.isAdmin', false));
});

it('is light by default and dark only for who picked it', function () {
    $this->get(route('login'))->assertOk()->assertViewHas('appearance', 'light')->assertDontSee('class="dark"', false);
    $this->withUnencryptedCookie('appearance', 'dark')
        ->get(route('login'))
        ->assertViewHas('appearance', 'dark')
        ->assertSee('class="dark"', false);
});
