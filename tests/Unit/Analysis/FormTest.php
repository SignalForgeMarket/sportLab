<?php

use App\Analysis\Form;
use App\Models\Game;
use Carbon\CarbonImmutable;

function formTestGame(string $day, string $home, string $away, int $hs, int $as, ?array $hp = null, ?array $ap = null, string $id = '1'): Game
{
    return new Game([
        'espn_id' => $id, 'day' => $day, 'home_id' => $home, 'away_id' => $away,
        'home_score' => $hs, 'away_score' => $as, 'home_periods' => $hp, 'away_periods' => $ap,
    ]);
}

it('lists one team games newest first before a day', function () {
    $games = [
        formTestGame('2026-10-01', '1', '2', 24, 17, [7, 7, 3, 7], [0, 10, 7, 0], 'a'),
        formTestGame('2026-10-15', '3', '1', 10, 20, null, null, 'b'),
        formTestGame('2026-10-08', '4', '5', 30, 3, null, null, 'c'),
        formTestGame('2026-10-22', '1', '6', 14, 14, null, null, 'd'),
    ];

    $rows = Form::teamGames($games, '1', CarbonImmutable::parse('2026-10-22'));

    expect($rows)->toBe([
        ['day' => '2026-10-15', 'home' => false, 'own' => 20, 'opp' => 10, 'own_periods' => [], 'opp_periods' => [], 'event_id' => 'b'],
        ['day' => '2026-10-01', 'home' => true, 'own' => 24, 'opp' => 17, 'own_periods' => [7, 7, 3, 7], 'opp_periods' => [0, 10, 7, 0], 'event_id' => 'a'],
    ]);
});

it('lists every game with no limit', function () {
    $games = [formTestGame('2026-10-01', '1', '2', 1, 0), formTestGame('2026-10-22', '2', '1', 2, 2)];

    expect(array_column(Form::teamGames($games, '1', null), 'day'))->toBe(['2026-10-22', '2026-10-01']);
});

it('gives the result letter', function () {
    expect(Form::result(['own' => 3, 'opp' => 1]))->toBe('W')
        ->and(Form::result(['own' => 0, 'opp' => 1]))->toBe('L')
        ->and(Form::result(['own' => 1, 'opp' => 1]))->toBe('T')
        ->and(Form::result(['own' => 1, 'opp' => 1], 'D'))->toBe('D');
});

it('counts the current streak', function () {
    $games = [['own' => 2, 'opp' => 1], ['own' => 3, 'opp' => 0], ['own' => 0, 'opp' => 1], ['own' => 1, 'opp' => 0]];

    expect(Form::streak($games))->toBe('W2')
        ->and(Form::streak([['own' => 1, 'opp' => 1], ['own' => 0, 'opp' => 0]], 'D'))->toBe('D2')
        ->and(Form::streak([['own' => 0, 'opp' => 3]]))->toBe('L1')
        ->and(Form::streak([]))->toBeNull();
});

it('builds a record', function () {
    $games = [['own' => 2, 'opp' => 1], ['own' => 1, 'opp' => 1], ['own' => 0, 'opp' => 1], ['own' => 4, 'opp' => 0]];

    expect(Form::record($games))->toBe('2-1-1')
        ->and(Form::record($games, true))->toBe('2-1-1')
        ->and(Form::record([['own' => 2, 'opp' => 1], ['own' => 0, 'opp' => 1], ['own' => 0, 'opp' => 2]]))->toBe('1-2')
        ->and(Form::record([['own' => 0, 'opp' => 0], ['own' => 1, 'opp' => 0]], true))->toBe('1-1-0')
        ->and(Form::record([]))->toBe('');
});

it('averages values to one decimal', function () {
    expect(Form::avg([1, 2, 2]))->toBe(1.7)
        ->and(Form::avg([]))->toBeNull();
});

it('builds a period line with halves from quarters', function () {
    $games = [
        ['own' => 24, 'opp' => 17, 'own_periods' => [7, 7, 3, 7], 'opp_periods' => [0, 10, 7, 0]],
        ['own' => 30, 'opp' => 20, 'own_periods' => [3, 7, 10, 7, 3], 'opp_periods' => [7, 3, 0, 7, 3]],
        ['own' => 10, 'opp' => 7, 'own_periods' => [], 'opp_periods' => []],
    ];

    expect(Form::periodLine($games, 4))->toBe([
        'games' => 2,
        'quarters_for' => [5.0, 7.0, 6.5, 7.0],
        'quarters_against' => [3.5, 6.5, 3.5, 3.5],
        'first_half_for' => 12.0,
        'first_half_against' => 10.0,
        'second_half_for' => 13.5,
        'second_half_against' => 7.0,
        'game_for' => 27.0,
        'game_against' => 18.5,
    ]);
});

it('has no halves with three periods', function () {
    $line = Form::periodLine([['own' => 3, 'opp' => 2, 'own_periods' => [1, 1, 1], 'opp_periods' => [0, 2, 0]]], 3);

    expect($line['quarters_for'])->toBe([1.0, 1.0, 1.0])
        ->and($line['first_half_for'])->toBeNull()
        ->and($line['second_half_against'])->toBeNull()
        ->and($line['game_for'])->toBe(3.0);
});

it('gives an empty period line with no full games', function () {
    expect(Form::periodLine([['own' => 1, 'opp' => 0, 'own_periods' => [1], 'opp_periods' => [0]]], 2))->toBe([
        'games' => 0, 'quarters_for' => [], 'quarters_against' => [],
        'first_half_for' => null, 'first_half_against' => null,
        'second_half_for' => null, 'second_half_against' => null,
        'game_for' => null, 'game_against' => null,
    ]);
});

it('builds season, last ten, last five and condition lines', function () {
    $game = fn (bool $home, int $own) => ['home' => $home, 'own' => $own, 'opp' => 0, 'own_periods' => [$own, 0], 'opp_periods' => [0, 0]];
    $games = [$game(true, 1), $game(false, 2), $game(true, 3), $game(false, 4), $game(true, 5), $game(true, 6)];

    $scoring = Form::scoring($games, true, 2);

    expect($scoring['season']['games'])->toBe(6)
        ->and($scoring['season']['game_for'])->toBe(3.5)
        ->and($scoring['last_ten']['games'])->toBe(6)
        ->and($scoring['last_five']['games'])->toBe(5)
        ->and($scoring['last_five']['game_for'])->toBe(3.0)
        ->and($scoring['condition']['games'])->toBe(4)
        ->and($scoring['condition']['first_half_for'])->toBe(3.8);
});

it('lists earlier meetings of two teams', function () {
    $games = [
        formTestGame('2025-10-01', '1', '2', 20, 10),
        formTestGame('2026-01-05', '2', '1', 14, 21),
        formTestGame('2026-09-10', '1', '2', 17, 17),
        formTestGame('2026-09-20', '2', '1', 3, 0),
        formTestGame('2026-10-01', '1', '3', 40, 0),
        formTestGame('2026-12-01', '1', '2', 9, 0),
    ];

    $h2h = Form::headToHead($games, ['id' => '1', 'abbr' => 'BUF'], ['id' => '2', 'abbr' => 'MIA'], CarbonImmutable::parse('2026-12-01'), 3);

    expect($h2h)->toBe([
        'away_wins' => 2,
        'home_wins' => 1,
        'ties' => 1,
        'seasons' => 3,
        'meetings' => [
            ['date' => '2026-09-20', 'home_abbr' => 'MIA', 'away_abbr' => 'BUF', 'home_score' => 3, 'away_score' => 0, 'winner_abbr' => 'MIA'],
            ['date' => '2026-09-10', 'home_abbr' => 'BUF', 'away_abbr' => 'MIA', 'home_score' => 17, 'away_score' => 17, 'winner_abbr' => null],
            ['date' => '2026-01-05', 'home_abbr' => 'MIA', 'away_abbr' => 'BUF', 'home_score' => 14, 'away_score' => 21, 'winner_abbr' => 'BUF'],
            ['date' => '2025-10-01', 'home_abbr' => 'BUF', 'away_abbr' => 'MIA', 'home_score' => 20, 'away_score' => 10, 'winner_abbr' => 'BUF'],
        ],
    ]);
});

it('counts every meeting with no limit', function () {
    $games = [formTestGame('2026-12-01', '1', '2', 9, 0)];

    $h2h = Form::headToHead($games, ['id' => '1', 'abbr' => 'BUF'], ['id' => '2', 'abbr' => 'MIA'], null, 2);

    expect($h2h['away_wins'])->toBe(1)
        ->and($h2h['meetings'])->toHaveCount(1);
});

it('lists the last games of one team against anyone', function () {
    $game = fn (string $day, string $home, string $away, string $ha, string $aa, int $hs, int $as) => new Game([
        'day' => $day, 'home_id' => $home, 'away_id' => $away, 'home_abbr' => $ha, 'away_abbr' => $aa,
        'home_score' => $hs, 'away_score' => $as,
    ]);
    $games = [
        $game('2026-10-01', '1', '2', 'BUF', 'MIA', 24, 17),
        $game('2026-10-08', '3', '1', 'NYJ', 'BUF', 10, 20),
        $game('2026-10-15', '1', '4', 'BUF', 'NE', 14, 14),
        $game('2026-10-22', '5', '6', 'KC', 'DEN', 30, 3),
        $game('2026-10-29', '7', '1', 'LAC', 'BUF', 31, 7),
        $game('2026-11-05', '1', '8', 'BUF', 'PIT', 9, 6),
        $game('2026-11-12', '9', '1', 'BAL', 'BUF', 3, 0),
        $game('2026-11-19', '1', '2', 'BUF', 'MIA', 1, 0),
    ];

    $rows = Form::recentGames($games, '1', CarbonImmutable::parse('2026-11-19'), 'T');

    expect($rows)->toBe([
        ['date' => '2026-11-12', 'home' => false, 'opponent_abbr' => 'BAL', 'own' => 0, 'opp' => 3, 'result' => 'L'],
        ['date' => '2026-11-05', 'home' => true, 'opponent_abbr' => 'PIT', 'own' => 9, 'opp' => 6, 'result' => 'W'],
        ['date' => '2026-10-29', 'home' => false, 'opponent_abbr' => 'LAC', 'own' => 7, 'opp' => 31, 'result' => 'L'],
        ['date' => '2026-10-15', 'home' => true, 'opponent_abbr' => 'NE', 'own' => 14, 'opp' => 14, 'result' => 'T'],
        ['date' => '2026-10-08', 'home' => false, 'opponent_abbr' => 'NYJ', 'own' => 20, 'opp' => 10, 'result' => 'W'],
    ]);
});

it('ranks the teams in attack and defense', function () {
    $g = fn (string $h, string $a, int $hs, int $as) => ['home_id' => $h, 'away_id' => $a, 'home_score' => $hs, 'away_score' => $as];
    $games = [
        $g('1', '2', 30, 10), // 1: 30 for, 10 against
        $g('3', '4', 20, 20),
        $g('2', '3', 25, 15),
        $g('4', '1', 10, 20),
        $g('1', '9', 99, 0), // 9 is not ranked; 1 still counts the game
    ];

    $units = Form::unitRanks($games, ['1', '2', '3', '4']);

    // For per game: 1 = 149/3, 2 = 35/2, 3 = 35/2, 4 = 30/2.
    // Against per game: 1 = 30/3, 2 = 45/2, 3 = 45/2, 4 = 40/2.
    expect($units['teams'])->toBe(4)
        ->and($units['ranks'])->toBe([
            '1' => ['offense' => 1, 'defense' => 1],
            '2' => ['offense' => 2, 'defense' => 3],
            '3' => ['offense' => 2, 'defense' => 3],
            '4' => ['offense' => 4, 'defense' => 2],
        ]);
});

it('leaves out teams with too few games to rank', function () {
    $g = fn (string $h, string $a, int $hs, int $as) => ['home_id' => $h, 'away_id' => $a, 'home_score' => $hs, 'away_score' => $as];
    $games = [
        $g('1', '2', 10, 0), $g('2', '1', 10, 0), $g('1', '2', 10, 0), $g('2', '1', 10, 0),
        $g('3', '1', 50, 0), // 3 played once: half the median (4) is 2
    ];

    $units = Form::unitRanks($games, ['1', '2', '3']);

    expect($units['teams'])->toBe(2)
        ->and($units['ranks'])->not->toHaveKey('3')
        ->and(Form::unitRanks([], ['1']))->toBe(['teams' => 0, 'ranks' => []]);
});
