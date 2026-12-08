<?php

use App\Analysis\Espn\EspnClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Analysis\EspnFixtures as F;

it('builds site and standings urls', function () {
    $espn = new EspnClient;

    expect($espn->site('/football/nfl/scoreboard'))->toBe(F::SITE.'/football/nfl/scoreboard')
        ->and($espn->standings('soccer/eng.1/standings'))->toBe(F::STANDINGS.'/soccer/eng.1/standings');
});

it('reads one JSON object', function () {
    Http::fake([F::SITE.'/a' => Http::response(['ok' => 1])]);

    expect((new EspnClient)->get(F::SITE.'/a'))->toBe(['ok' => 1]);
    Http::assertSent(fn (Request $r) => $r->hasHeader('Accept', 'application/json'));
});

it('reads a 403 again on the fallback host', function () {
    Http::fake([
        F::SITE.'/a' => Http::response('nope', 403),
        F::FALLBACK.'/a' => Http::response(['from' => 'fallback']),
    ]);

    expect((new EspnClient)->get(F::SITE.'/a'))->toBe(['from' => 'fallback']);
    Http::assertSentCount(2);
});

it('gives null for a 403 outside the site host, an error status, a list or a failed connection', function () {
    Http::fake([
        F::STANDINGS.'/s' => Http::response('nope', 403),
        F::SITE.'/500' => Http::response('boom', 500),
        F::SITE.'/list' => Http::response([1, 2, 3]),
        F::SITE.'/down' => Http::failedConnection(),
    ]);
    $espn = new EspnClient;

    expect($espn->get(F::STANDINGS.'/s'))->toBeNull()
        ->and($espn->get(F::SITE.'/500'))->toBeNull()
        ->and($espn->get(F::SITE.'/list'))->toBeNull()
        ->and($espn->get(F::SITE.'/down'))->toBeNull();
    // The standings 403 has no fallback host: one request only.
    Http::assertSentCount(4);
});

it('reads many urls in chunks, keeping the keys', function () {
    config(['analysis.espn.concurrency' => 2]);
    Http::fake([
        F::SITE.'/one' => Http::response(['n' => 1]),
        F::SITE.'/two' => Http::response(['n' => 2]),
        F::SITE.'/three' => Http::response('x', 404),
        F::SITE.'/four' => Http::response('nope', 403),
        F::FALLBACK.'/four' => Http::response(['n' => 4]),
        F::SITE.'/five' => Http::failedConnection(),
    ]);

    $out = (new EspnClient)->many([
        'a' => F::SITE.'/one',
        'b' => F::SITE.'/two',
        'c' => F::SITE.'/three',
        'd' => F::SITE.'/four',
        'e' => F::SITE.'/five',
    ]);

    expect($out)->toBe(['a' => ['n' => 1], 'b' => ['n' => 2], 'c' => null, 'd' => ['n' => 4], 'e' => null]);
});

it('shrinks each payload as it is read, failures included', function () {
    config(['analysis.espn.concurrency' => 2]);
    Http::fake([
        F::SITE.'/one' => Http::response(['n' => 1, 'big' => str_repeat('x', 1000)]),
        F::SITE.'/two' => Http::response('x', 500),
        F::SITE.'/three' => Http::response('nope', 403),
        F::FALLBACK.'/three' => Http::response(['n' => 3, 'big' => 'y']),
    ]);
    $calls = 0;

    $out = (new EspnClient)->many(
        ['a' => F::SITE.'/one', 'b' => F::SITE.'/two', 'c' => F::SITE.'/three'],
        function (array $payload) use (&$calls) {
            $calls++;

            return $payload['n'] * 10;
        },
    );

    expect($out)->toBe(['a' => 10, 'b' => null, 'c' => 30])
        ->and($calls)->toBe(2);
});

it('gives null for every url of a request that fails inside the pool', function () {
    Http::fake(fn () => throw new RuntimeException('pool broke'));

    expect((new EspnClient)->many(['a' => F::SITE.'/one', 'b' => F::SITE.'/two']))
        ->toBe(['a' => null, 'b' => null]);
});

it('gives null for every url of a pool that throws', function () {
    Http::fake(['*' => Http::response(['n' => 1])]);
    Log::spy();

    // A url that cannot be parsed breaks the whole pool.
    expect((new EspnClient)->many(['a' => F::SITE.'/one', 'b' => 'http://:80']))
        ->toBe(['a' => null, 'b' => null]);
    Log::shouldHaveReceived('info')->with('ESPN pool failed', Mockery::type('array'));
});

it('caches each read, transformed, and never caches a failure', function () {
    Http::fake([
        F::SITE.'/one' => Http::response(['keep' => 1, 'drop' => 2]),
        F::SITE.'/bad' => Http::response('x', 500),
    ]);
    $espn = new EspnClient;
    $shrink = fn (array $p) => ['keep' => $p['keep']];

    $first = $espn->cachedMany(['k1' => F::SITE.'/one', 'k2' => F::SITE.'/bad'], 60, $shrink);
    expect($first)->toBe(['k1' => ['keep' => 1], 'k2' => null])
        ->and(Cache::get('espn:k1'))->toBe(['keep' => 1])
        ->and(Cache::has('espn:k2'))->toBeFalse();

    // The second read of k1 is a cache hit; k2 is read again.
    $second = $espn->cachedMany(['k1' => F::SITE.'/one', 'k2' => F::SITE.'/bad'], 60, $shrink);
    expect($second)->toBe(['k1' => ['keep' => 1], 'k2' => null]);
    Http::assertSentCount(3);
});

it('reads one cached url', function () {
    Http::fake([F::SITE.'/one' => Http::response(['n' => 1])]);
    $espn = new EspnClient;

    expect($espn->cached('one', F::SITE.'/one', 60))->toBe(['n' => 1])
        ->and($espn->cached('one', F::SITE.'/one', 60))->toBe(['n' => 1]);
    Http::assertSentCount(1);
});
