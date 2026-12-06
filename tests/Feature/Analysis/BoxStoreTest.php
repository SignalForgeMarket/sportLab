<?php

use App\Analysis\BoxStore;
use App\Analysis\League;
use App\Models\EspnBox;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Analysis\EspnFixtures as F;

it('gives nothing for no event ids', function () {
    Http::fake();

    expect(app(BoxStore::class)->load(League::get('basketball/nba'), ['', '']))->toBe([]);
    Http::assertNothingSent();
});

it('reads each box once from ESPN and then from the database', function () {
    $league = League::get('basketball/nba');
    Http::fake([
        F::SITE.'/basketball/nba/summary?event=11' => Http::response(F::boxscore([
            '1' => [['a1', true], ['a2', false]],
        ])),
        F::SITE.'/basketball/nba/summary?event=12' => Http::response('x', 500),
    ]);

    $out = app(BoxStore::class)->load($league, ['11', '12', '11']);

    expect($out)->toHaveKeys(['11'])
        ->and($out)->not->toHaveKey('12')
        ->and($out['11']['played'])->toBe(['1' => ['a1', 'a2']])
        ->and($out['11']['starters'])->toBe(['1' => ['a1']]);
    $stored = EspnBox::query()->where('sport', 'basketball/nba')->where('event_id', '11')->sole();
    expect($stored->played)->toBe(['1' => ['a1', 'a2']])
        ->and($stored->athletes)->toBe([]);

    // Second load: 11 comes from the database, only 12 is read again.
    $again = app(BoxStore::class)->load($league, ['11', '12']);
    expect($again['11']['starters'])->toBe(['1' => ['a1']]);
    Http::assertSentCount(3);
});
