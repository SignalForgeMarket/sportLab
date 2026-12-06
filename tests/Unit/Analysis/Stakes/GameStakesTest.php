<?php

use App\Analysis\Stakes\GameStakes;
use App\Analysis\Stakes\Rule;
use App\Analysis\Stakes\Standing;
use App\Analysis\Stakes\Standings;

/**
 * One ESPN standings entry: wins, losses and ties as separate stats, plus
 * any extra stat (playoffSeed, points, rank) and an optional note.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function stakesEntry(int|string $id, int $wins, int $losses, int $ties = 0, array $extra = []): array
{
    $stats = [
        ['name' => 'wins', 'value' => $wins],
        ['name' => 'losses', 'value' => $losses],
        ['name' => 'ties', 'value' => $ties],
    ];
    foreach ($extra as $name => $value) {
        if (! in_array($name, ['note', 'vsconf'], true)) {
            $stats[] = ['name' => $name, 'value' => $value];
        }
    }
    if (isset($extra['vsconf'])) {
        $stats[] = ['name' => 'vsConf', 'type' => 'vsconf', 'summary' => $extra['vsconf']];
    }
    $entry = [
        'team' => ['id' => (string) $id, 'abbreviation' => "T{$id}", 'displayName' => "Team {$id}"],
        'stats' => $stats,
    ];
    if (isset($extra['note'])) {
        $entry['note'] = ['description' => $extra['note']];
    }

    return $entry;
}

/**
 * @param  list<array<string, mixed>>  $entries
 * @return array<string, mixed>
 */
function stakesGroup(string $name, array $entries): array
{
    return ['name' => $name, 'standings' => ['entries' => $entries]];
}

/** An NBA conference of 15 teams, two games left: team i has 62 - 2i wins. */
function nbaPayload(): array
{
    $entries = [];
    for ($i = 1; $i <= 15; $i++) {
        $wins = 62 - 2 * $i;
        $entries[] = stakesEntry($i, $wins, 80 - $wins, 0, ['playoffSeed' => $i]);
    }

    return ['children' => [stakesGroup('East', $entries)]];
}

/** An NFL conference: four divisions of four, two games left. */
function nflPayload(): array
{
    $children = [];
    $id = 1;
    foreach (['East', 'North', 'South', 'West'] as $division) {
        $entries = [];
        foreach ([12, 10, 8, 4] as $j => $wins) {
            $wins += ($division === 'West' ? -1 : 0) + ($j === 1 && $division === 'North' ? 1 : 0);
            $entries[] = stakesEntry($id++, $wins, 15 - $wins);
        }
        $children[] = stakesGroup("AFC {$division}", $entries);
    }

    return ['children' => [['name' => 'AFC', 'children' => $children]]];
}

/**
 * An eight-team soccer league (14 games, 12 played) with marked zones, plus
 * a second league where nobody plays today.
 */
function soccerPayload(): array
{
    $rows = [
        [1, 9, 1, 2, 'Champions League'],
        [2, 8, 1, 3, 'Champions League'],
        [3, 7, 3, 2, 'Europa League'],
        [4, 5, 4, 3, null],
        [5, 4, 5, 3, null],
        [6, 3, 7, 2, null],
        [7, 2, 8, 2, 'Relegation'],
        [8, 2, 9, 1, 'Relegation'],
    ];
    $entries = [];
    foreach ($rows as $index => [$id, $wins, $losses, $ties, $note]) {
        $extra = ['rank' => $index + 1, 'points' => 3 * $wins + $ties];
        if ($note !== null) {
            $extra['note'] = $note;
        }
        $entries[] = stakesEntry($id, $wins, $losses, $ties, $extra);
    }

    return ['children' => [
        stakesGroup('Premier League', $entries),
        stakesGroup('Other League', [stakesEntry(50, 1, 1, 1)]),
    ]];
}

function stakesRow(string $id, int $wins, int $losses, int $ties = 0, ?string $division = null, string $group = 'G', ?int $seed = null): Standing
{
    return new Standing($id, $group, $wins, $losses, $ties, $seed, division: $division);
}

/** Every chance is in [0, 1] and a win never hurts. */
function expectSaneChances(array $stakes): void
{
    foreach (['chance', 'chance_if_win', 'chance_if_loss'] as $key) {
        expect($stakes[$key])->toBeFloat()->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0);
    }
    expect($stakes['chance_if_win'])->toBeGreaterThanOrEqual($stakes['chance_if_loss']);
}

describe('forTeams', function () {
    it('gives nothing for an unknown league or a preseason game', function () {
        expect(GameStakes::forTeams('mlb', nbaPayload(), ['1' => '2'], 2))->toBe([])
            ->and(GameStakes::forTeams('nba', nbaPayload(), ['1' => '2'], 1))->toBe([]);
    });

    it('makes every postseason game high, known team or not', function () {
        $out = GameStakes::forTeams('nba', nbaPayload(), ['3' => '4', '999' => null], 3);

        expect($out['3'])->toMatchArray([
            'level' => 'high', 'reason' => 'postseason', 'kind' => 'seeds', 'line' => 10,
            'group' => 'East', 'seed' => 3, 'games_left' => 2, 'chance' => null, 'zone' => null,
        ])->and($out['999'])->toBe([
            'level' => 'high', 'reason' => 'postseason', 'kind' => 'seeds', 'line' => 10,
            'group' => null, 'seed' => null, 'games_left' => null, 'chance' => null,
            'chance_if_win' => null, 'chance_if_loss' => null, 'zone' => null, 'zone_label' => null,
        ]);
    });

    it('reads the NBA race: clinched, eliminated and the teams on the line', function () {
        $playing = ['1' => '2', '2' => '1', '15' => null, '10' => '11', '11' => '10', '12' => null, '9' => null, '404' => null];
        $out = GameStakes::forTeams('nba', nbaPayload(), $playing, 2);

        expect($out)->not->toHaveKey('404')
            ->and($out['1'])->toMatchArray(['level' => 'low', 'reason' => 'clinched', 'seed' => 1, 'games_left' => 2])
            ->and($out['2']['reason'])->toBe('clinched')
            ->and($out['9']['reason'])->toBe('clinched')
            ->and($out['15'])->toMatchArray(['level' => 'none', 'reason' => 'eliminated'])
            ->and($out['12']['reason'])->toBe('eliminated')
            ->and($out['10'])->toMatchArray(['level' => 'high', 'reason' => 'race'])
            ->and($out['11'])->toMatchArray(['level' => 'high', 'reason' => 'race']);
    });

    it('reports the chances of a team in the race', function () {
        $out = GameStakes::forTeams('nba', nbaPayload(), ['10' => '11', '11' => '10'], 2);

        expectSaneChances($out['10']);
        expect($out['10']['chance'])->toBeGreaterThan($out['11']['chance']);
    });

    it('is deterministic: the same standings give the same stakes', function () {
        $playing = ['10' => '11', '11' => '10'];

        expect(GameStakes::forTeams('nba', nbaPayload(), $playing, 2))
            ->toBe(GameStakes::forTeams('nba', nbaPayload(), $playing, null));
    });

    it('reads the NFL race with divisions', function () {
        $playing = ['1' => '5', '5' => '1', '2' => '6', '6' => '2', '3' => '7', '4' => null, '14' => '15', '15' => '14', '11' => '12'];
        $out = GameStakes::forTeams('nfl', nflPayload(), $playing, 2);

        expect($out['4'])->toMatchArray(['level' => 'none', 'reason' => 'eliminated'])
            ->and($out['15']['reason'])->toBe('eliminated')
            ->and($out['1'])->toMatchArray(['level' => 'low', 'reason' => 'safe', 'group' => 'AFC'])
            ->and($out['2'])->toMatchArray(['level' => 'high', 'reason' => 'race'])
            ->and($out['14'])->toMatchArray(['level' => 'high', 'reason' => 'race'])
            ->and($out['3'])->toMatchArray(['level' => 'low', 'reason' => 'long_shot'])
            ->and($out['11']['reason'])->toBe('long_shot');
        expectSaneChances($out['2']);
    });

    it('reads college football bowl stakes', function () {
        $payload = ['children' => [
            stakesGroup('SEC', [
                stakesEntry(1, 8, 1, 0, ['playoffSeed' => 1]),
                stakesEntry(2, 6, 4),
                stakesEntry(3, 1, 8),
                stakesEntry(4, 5, 6),
                stakesEntry(5, 0, 6),
            ]),
            stakesGroup('FBS Independents', [stakesEntry(6, 9, 0, 0, ['playoffSeed' => 1])]),
        ]];
        $out = GameStakes::forTeams('bowl', $payload, ['1' => '2', '2' => '1', '3' => null, '4' => null, '5' => null, '6' => null, '7' => null], 2);

        expect($out)->not->toHaveKey('7')
            ->and($out['1'])->toMatchArray(['level' => 'high', 'reason' => 'conference_title', 'kind' => 'bowl', 'line' => 6])
            ->and($out['2'])->toMatchArray(['level' => 'low', 'reason' => 'bowl_eligible'])
            ->and($out['6'])->toMatchArray(['level' => 'low', 'reason' => 'bowl_eligible'])
            ->and($out['3'])->toMatchArray(['level' => 'none', 'reason' => 'eliminated', 'games_left' => 3])
            // 5-6 with one game left: this game decides it.
            ->and($out['4'])->toMatchArray(['level' => 'high', 'reason' => 'race'])
            // 0-6: six wins from six games left.
            ->and($out['5'])->toMatchArray(['level' => 'none', 'reason' => 'out_of_race']);
    });

    it('reads the college basketball race for a top conference seed', function () {
        $payload = ['children' => [
            stakesGroup('Big Ten', [
                stakesEntry(1, 25, 3, 0, ['vsconf' => '16-1']),
                stakesEntry(2, 22, 6, 0, ['vsconf' => '14-3']),
                stakesEntry(3, 20, 8, 0, ['vsconf' => '12-5']),
                stakesEntry(4, 18, 10, 0, ['vsconf' => '10-7']),
                stakesEntry(5, 15, 13, 0, ['vsconf' => '8-9']),
                stakesEntry(6, 8, 20, 0, ['vsconf' => '2-15']),
                stakesEntry(7, 10, 2),
            ]),
            stakesGroup('ACC', [stakesEntry(20, 20, 8, 0, ['vsconf' => '12-5'])]),
        ]];
        $out = GameStakes::forTeams('ncaab', $payload, [
            '1' => '2', '2' => '1', '6' => '5', '5' => '6', '3' => '20', '4' => null, '7' => '1',
        ], 2);

        expect($out)->not->toHaveKey('7')
            ->and($out['1'])->toMatchArray(['level' => 'low', 'reason' => 'top_seed', 'kind' => 'conference', 'line' => 4, 'games_left' => 1])
            ->and($out['2']['reason'])->toBe('top_seed')
            ->and($out['6'])->toMatchArray(['level' => 'low', 'reason' => 'no_top_seed'])
            ->and($out['5'])->toMatchArray(['level' => 'low', 'reason' => 'no_top_seed'])
            ->and($out['3'])->toMatchArray(['level' => 'low', 'reason' => 'non_conference'])
            ->and($out['4'])->toMatchArray(['level' => 'low', 'reason' => 'non_conference']);
    });

    it('reads a race on the conference record, weighted by the overall record', function () {
        $payload = ['children' => [stakesGroup('Big East', [
            stakesEntry(1, 25, 3, 0, ['vsconf' => '15-1']),
            stakesEntry(2, 22, 6, 0, ['vsconf' => '13-3']),
            stakesEntry(3, 20, 8, 0, ['vsconf' => '11-5']),
            stakesEntry(4, 18, 10, 0, ['vsconf' => '10-6']),
            stakesEntry(5, 17, 11, 0, ['vsconf' => '10-6']),
            stakesEntry(6, 12, 16, 0, ['vsconf' => '6-10']),
        ])]];
        $out = GameStakes::forTeams('ncaab', $payload, ['4' => '5', '5' => '4'], 2);

        expect($out['4']['reason'])->toBe('race')
            ->and($out['4']['level'])->toBe('high')
            ->and($out['4']['games_left'])->toBe(2);
    });

    it('reads a soccer table by its zones', function () {
        $out = GameStakes::forTeams('table', soccerPayload(), [
            '1' => '2', '2' => '1', '3' => '4', '4' => '3', '5' => '99', '6' => '7', '7' => '6', '8' => null,
        ], 2);

        expect(array_keys($out))->toBe([1, 2, 3, 4, 5, 6, 7, 8])
            ->and($out['1'])->toMatchArray(['level' => 'high', 'reason' => 'title_race', 'kind' => 'table', 'zone' => 'title', 'zone_label' => null, 'line' => 1, 'seed' => 1, 'games_left' => 2, 'group' => 'Premier League'])
            ->and($out['2'])->toMatchArray(['reason' => 'title_race', 'zone' => 'title'])
            ->and($out['3'])->toMatchArray(['reason' => 'qualification_race', 'zone' => 'top', 'zone_label' => 'Champions League', 'line' => 2])
            ->and($out['5'])->toMatchArray(['level' => 'none', 'reason' => 'nothing_to_play'])
            ->and($out['7'])->toMatchArray(['reason' => 'relegation_fight', 'zone' => 'bottom', 'zone_label' => 'Relegation', 'line' => 7]);
        foreach ($out as $stakes) {
            expectSaneChances($stakes);
        }
        // First plays second for the title.
        expect($out['1']['chance'])->toBeGreaterThan($out['2']['chance'])
            ->and($out['1']['chance'] + $out['2']['chance'])->toBeLessThanOrEqual(1.002);
    });

    it('gives a soccer team early in the season with nothing in reach a low "early season"', function () {
        $payload = ['children' => [stakesGroup('Liga', [
            stakesEntry(1, 2, 0, 0, ['points' => 100, 'rank' => 1]),
            stakesEntry(2, 1, 1, 0, ['points' => 3, 'rank' => 2]),
            stakesEntry(3, 0, 2, 0, ['points' => 0, 'rank' => 3]),
        ])]];
        $out = GameStakes::forTeams('table', $payload, ['2' => '3', '3' => '2'], 2, 10);

        expect($out['2'])->toMatchArray(['level' => 'low', 'reason' => 'early_season', 'games_left' => 8, 'zone' => 'title', 'chance' => 0.0]);
    });
});

describe('the building blocks', function () {
    it('counts the games left, never below zero', function () {
        $rule = Rule::for('nfl');

        expect(GameStakes::gamesLeft(stakesRow('1', 10, 5), $rule))->toBe(2)
            ->and(GameStakes::gamesLeft(stakesRow('1', 10, 10), $rule))->toBe(0);
    });

    it('shrinks the win rate toward one half', function () {
        $rule = Rule::for('nfl');

        expect(GameStakes::winRate(stakesRow('1', 0, 0), $rule))->toBe(0.5)
            ->and(GameStakes::winRate(stakesRow('1', 4, 0), $rule))->toBe(0.75)
            ->and(GameStakes::winRate(stakesRow('1', 0, 4), $rule))->toBe(0.25);
    });

    it('counts wild cards after the division places', function () {
        $group = [stakesRow('1', 1, 1, 0, 'A'), stakesRow('2', 1, 1, 0, 'A'), stakesRow('3', 1, 1, 0, 'B'), stakesRow('4', 1, 1)];

        expect(GameStakes::wildcards($group, Rule::for('nfl')))->toBe(5)
            ->and(GameStakes::wildcards($group, Rule::for('nhl')))->toBe(2)
            ->and(GameStakes::wildcards($group, Rule::for('nba')))->toBe(10);
    });

    it('finds a team that can still win its division not eliminated', function () {
        $rule = new Rule('seeds', 10, 1, 4, 0.15, 0.06, divisions: true);
        $row = stakesRow('1', 0, 8, 0, 'A');
        $group = [$row, stakesRow('2', 2, 6, 0, 'A'), stakesRow('3', 9, 0, 0, 'B')];

        expect(GameStakes::eliminated($row, $group, $rule))->toBeFalse();
    });

    it('eliminates a team out of its division when no wild card is left', function () {
        // Two divisions, two places: no wild card.
        $rule = new Rule('seeds', 10, 2, 4, 0.15, 0.06, divisions: true);
        $row = stakesRow('1', 1, 8, 0, 'A');
        $group = [$row, stakesRow('2', 8, 1, 0, 'A'), stakesRow('3', 0, 9, 0, 'B')];

        expect(GameStakes::eliminated($row, $group, $rule))->toBeTrue();
    });

    it('clinches by the division and by the wild cards', function () {
        $rule = Rule::for('nfl');
        $leader = stakesRow('1', 15, 0, 0, 'A');
        $group = [$leader, stakesRow('2', 5, 10, 0, 'A'), stakesRow('3', 14, 1, 0, 'B')];

        expect(GameStakes::clinched($leader, $group, $rule))->toBeTrue();

        $nba = Rule::for('nba');
        $row = stakesRow('1', 50, 30);
        expect(GameStakes::clinched($row, [$row, stakesRow('2', 40, 40)], $nba))->toBeTrue()
            ->and(GameStakes::eliminated($row, [$row, stakesRow('2', 40, 40)], $nba))->toBeFalse();
    });

    it('picks division winners first, then the best of the rest', function () {
        $finals = ['1' => 10.0, '2' => 9.0, '3' => 3.0, '4' => 8.0, '5' => 7.0, '6' => 6.0];
        $divisionOf = ['1' => 'A', '2' => 'A', '3' => 'B', '4' => null, '5' => '', '6' => 'B'];

        expect(GameStakes::divisionQualifiers($finals, $divisionOf, 3))->toBe(['1' => true, '6' => true, '2' => true])
            ->and(GameStakes::divisionQualifiers($finals, $divisionOf, 4, 2))->toBe(['1' => true, '2' => true, '6' => true, '3' => true])
            ->and(GameStakes::divisionQualifiers($finals, $divisionOf, 1))->toBe(['1' => true, '6' => true]);
    });

    it('splits a tie on the line', function (string $team, int $line, float $expected) {
        $finals = ['a' => 10.0, 'b' => 8.0, 'c' => 8.0, 'd' => 8.0, 'e' => 5.0];

        expect(GameStakes::placeChance($team, $finals, $line))->toBe($expected);
    })->with([
        'clear above' => ['a', 1, 1.0],
        'clear below' => ['e', 3, 0.0],
        'no slot' => ['b', 1, 0.0],
        'all fit' => ['b', 4, 1.0],
        'one of three' => ['b', 2, 1 / 3],
        'two of three' => ['c', 3, 2 / 3],
    ]);

    it('sums the binomial tail', function () {
        expect(GameStakes::atLeast(0, 5, 0.3))->toBe(1.0)
            ->and(GameStakes::atLeast(-1, 0, 0.3))->toBe(1.0)
            ->and(GameStakes::atLeast(1, 0, 0.3))->toBe(0.0)
            ->and(GameStakes::atLeast(2, 2, 0.5))->toBe(0.25)
            ->and(GameStakes::atLeast(1, 2, 0.5))->toBe(0.75)
            ->and(GameStakes::atLeast(3, 5, 0.5))->toEqualWithDelta(0.5, 1e-12);
    });

    it('sets the level from the leverage', function (float $leverage, string $level) {
        expect(GameStakes::levelFor($leverage, Rule::for('nfl')))->toBe($level);
    })->with([[0.5, 'high'], [0.15, 'high'], [0.1, 'medium'], [0.06, 'medium'], [0.05, 'low'], [0.0, 'low']]);

    it('simulates a group deterministically, for opponents inside or outside it', function () {
        $rule = Rule::for('nba');
        $group = [];
        for ($i = 1; $i <= 12; $i++) {
            $group[] = stakesRow((string) $i, 50 - 2 * $i, 30 + 2 * $i);
        }
        $playing = ['10' => '11', '11' => '10', '9' => null, '5' => 'X', '99' => '1'];
        $first = GameStakes::simulateGroup($group, $rule, $playing, 200, 11);

        expect($first)->toBe(GameStakes::simulateGroup($group, $rule, $playing, 200, 11))
            ->and(array_keys($first))->toBe([10, 11, 9, 5])
            ->and(GameStakes::simulateGroup($group, $rule, $playing, 200, 12))->not->toBe($first);
        foreach ($first as [$now, $win, $loss]) {
            expect($now)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0)
                ->and($win)->toBeGreaterThanOrEqual($loss);
        }
        // Tenth and eleventh: a win today is worth a lot.
        expect($first['10'][1] - $first['10'][2])->toBeGreaterThan(0.1);
    });
});

describe('bowl stakes on custom thresholds', function () {
    it('reads the low reasons from the chance', function (int $wins, int $losses, string $level, string $reason) {
        // Thresholds no leverage reaches: every open race reads low.
        $rule = new Rule('bowl', 12, 6, 4, 2.0, 1.5);
        $out = GameStakes::bowlStakes(['1' => stakesRow('1', $wins, $losses)], $rule, ['1' => null]);

        expect($out['1'])->toMatchArray(['level' => $level, 'reason' => $reason]);
    })->with([
        'early, open' => [2, 2, 'low', 'early_season'],
        'late, open' => [4, 4, 'low', 'race'],
        'far behind' => [1, 5, 'low', 'long_shot'],
        'nearly there' => [5, 0, 'low', 'safe'],
    ]);

    it('reads a medium race', function () {
        $rule = new Rule('bowl', 12, 6, 4, 0.9, 0.1);
        $out = GameStakes::bowlStakes(['1' => stakesRow('1', 4, 4)], $rule, ['1' => null]);

        expect($out['1'])->toMatchArray(['level' => 'medium', 'reason' => 'race']);
    });

    it('needs half a season played for the conference title', function () {
        $out = GameStakes::bowlStakes(['1' => stakesRow('1', 4, 0, 0, null, 'SEC', 1)], Rule::for('bowl'), ['1' => null]);

        expect($out['1']['reason'])->not->toBe('conference_title');
    });
});

describe('soccer tables', function () {
    it('reads the zones from the notes', function () {
        $group = [
            new Standing('1', 'L', 0, 0, 0, null, rank: 1, note: 'Champions'),
            new Standing('2', 'L', 0, 0, 0, null, rank: 2, note: 'Europa'),
            new Standing('3', 'L', 0, 0, 0, null, rank: 3, note: 'Europa'),
            new Standing('4', 'L', 0, 0, 0, null),
            new Standing('5', 'L', 0, 0, 0, null, note: 'Relegation playoff'),
            new Standing('6', 'L', 0, 0, 0, null, note: 'Relegation'),
        ];

        expect(GameStakes::zones($group))->toBe([
            ['zone' => 'title', 'label' => null, 'lo' => 1, 'hi' => 1],
            ['zone' => 'top', 'label' => 'Europa', 'lo' => 1, 'hi' => 3],
            ['zone' => 'bottom', 'label' => 'Relegation playoff', 'lo' => 5, 'hi' => 6],
            ['zone' => 'bottom', 'label' => 'Relegation', 'lo' => 6, 'hi' => 6],
        ]);
    });

    it('reads the low reasons of a table on custom thresholds', function () {
        $rule = new Rule('table', 0, 1, 6, 2.0, 1.5);
        $table = Standings::parse(soccerPayload(), true);
        $out = GameStakes::tableStakes($table, $rule, ['1' => '2', '2' => '1', '3' => null, '6' => '7', '7' => '6']);

        expect($out['1'])->toMatchArray(['level' => 'low', 'reason' => 'race'])
            ->and($out['3'])->toMatchArray(['level' => 'low', 'reason' => 'long_shot'])
            ->and($out['6'])->toMatchArray(['level' => 'low', 'reason' => 'race', 'zone' => 'bottom'])
            ->and($out['6']['chance'])->toBeGreaterThanOrEqual(0.15)->toBeLessThanOrEqual(0.85);
    });

    it('simulates a table deterministically', function () {
        $rule = Rule::for('table');
        $group = array_values(Standings::parse(soccerPayload(), true));
        $group = array_slice($group, 0, 8);
        $zones = GameStakes::zones($group);
        $targets = ['1' => '2', '2' => '1', '8' => null];
        $first = GameStakes::simulateTable($group, $rule, $targets, $zones, 14, 300);

        expect($first)->toBe(GameStakes::simulateTable($group, $rule, $targets, $zones, 14, 300))
            ->and($first['1'])->toHaveCount(count($zones));
        foreach ($first as $byZone) {
            foreach ($byZone as [$now, $win, $loss]) {
                expect($now)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0)
                    ->and($win)->toBeGreaterThanOrEqual($loss);
            }
        }
    });
});
