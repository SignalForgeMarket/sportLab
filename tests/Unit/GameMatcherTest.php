<?php

use App\Analysis\Kalshi\GameMatcher;

/** @return array<string, mixed> */
function espnGame(string $away, string $home, string $start, string $awayPlace = '', string $homePlace = ''): array
{
    return [
        'start_time' => $start,
        'home' => ['abbr' => $home, 'location' => $homePlace],
        'away' => ['abbr' => $away, 'location' => $awayPlace],
    ];
}

/** @return array{ticker: string, title: string} */
function kalshiEvent(string $ticker, string $title = 'A vs B'): array
{
    return ['ticker' => $ticker, 'title' => $title];
}

it('matches the pair of team codes on the Eastern day of the game', function (string $sport, array $game, string $ticker, bool $homeFirst) {
    expect(GameMatcher::find($sport, $game, [kalshiEvent($ticker)]))
        ->toBe(['ticker' => $ticker, 'same_day' => true, 'home_first' => $homeFirst]);
})->with([
    // 01:15Z is still the 14th in New York; ESPN JAX is Kalshi JAC.
    'nfl' => ['football/nfl', fn () => espnGame('PIT', 'JAX', '2026-12-15T01:15Z'), 'KXNFLGAME-26DEC14PITJAC', false],
    'nba codes' => ['basketball/nba', fn () => espnGame('NY', 'NO', '2026-12-17T01:00Z'), 'KXNBAGAME-26DEC16NYKNOP', false],
    'soccer, home first' => ['soccer/eng.1', fn () => espnGame('TOT', 'LIV', '2026-12-19T15:00Z'), 'KXEPLGAME-26DEC19LFCTOT', true],
]);

it('scopes the codes to the league', function () {
    expect(GameMatcher::codes('soccer/nor.1', 'ROS'))->toBe(['ROS', 'RBK'])
        ->and(GameMatcher::codes('soccer/arg.1', 'ROS'))->toContain('CARC')->not->toContain('RBK')
        ->and(GameMatcher::codes('soccer/unknown.1', 'xyz'))->toBe(['XYZ']);
});

it('never finds a short code inside the pair of another game', function () {
    // Holy Cross (HC) is inside MOH|CIN.
    $game = espnGame('HC', 'CIN', '2026-09-19T17:00Z', 'Holy Cross', 'Cincinnati');

    expect(GameMatcher::find('football/college-football', $game, [
        kalshiEvent('KXNCAAFGAME-26SEP19MOHCIN', 'Miami (OH) vs Cincinnati'),
    ]))->toBeNull();
});

it('takes the game of the same day before the one of the next day', function () {
    $game = espnGame('BOS', 'NY', '2026-12-16T00:30Z');

    expect(GameMatcher::find('basketball/nba', $game, [
        kalshiEvent('KXNBAGAME-26DEC16NYKBOS'),
        kalshiEvent('KXNBAGAME-26DEC15BOSNYK'),
    ])['ticker'])->toBe('KXNBAGAME-26DEC15BOSNYK')
        ->and(GameMatcher::find('basketball/nba', $game, [kalshiEvent('KXNBAGAME-26DEC16NYKBOS')])['same_day'])->toBeFalse()
        ->and(GameMatcher::find('basketball/nba', $game, [kalshiEvent('KXNBAGAME-26DEC18NYKBOS')]))->toBeNull();
});

it('uses the names only when both are exactly the ESPN locations', function () {
    $sport = 'basketball/mens-college-basketball';
    $state = espnGame('STBK', 'OSU2', '2026-12-16T00:00Z', 'Stony Brook', 'Ohio State');
    $event = kalshiEvent('KXNCAAMBGAME-26DEC15STONOSU', 'Stony Brook vs Ohio St.');

    expect(GameMatcher::find($sport, $state, [$event])['ticker'])->toBe($event['ticker'])
        // "Ohio" is not "Ohio State".
        ->and(GameMatcher::find($sport, espnGame('STBK', 'OHIO', '2026-12-16T00:00Z', 'Stony Brook', 'Ohio'), [$event]))->toBeNull();
});

it('gives nothing when two events match or the ticker is strange', function () {
    $game = espnGame('BOS', 'NY', '2026-12-16T00:30Z');

    expect(GameMatcher::find('basketball/nba', $game, [
        kalshiEvent('KXNBAGAME-26DEC15BOSNYK'),
        kalshiEvent('KXNBAGAME-26DEC15NYKBOS'),
    ]))->toBeNull()
        ->and(GameMatcher::find('basketball/nba', $game, [kalshiEvent('KXNBAGAME'), kalshiEvent('KXNBAGAME-26XXX15BOSNYK')]))->toBeNull()
        ->and(GameMatcher::find('basketball/nba', espnGame('BOS', 'NY', ''), [kalshiEvent('KXNBAGAME-26DEC15BOSNYK')]))->toBeNull();
});
