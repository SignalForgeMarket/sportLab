<?php

use App\Analysis\Injuries;

it('normalizes depth chart position keys', function (string $key, string $expected) {
    expect(Injuries::positionKey($key))->toBe($expected);
})->with([
    ['wr1', 'wr'],
    ['QB', 'qb'],
    ['lde', 'de'],
    ['rcb', 'cb'],
    ['rdt', 'dt'],
    ['lt', 'lt'],
    ['rlb', 'rlb'],
    ['pg', 'pg'],
]);

it('reads the depth chart, best depth first', function () {
    $payload = ['depthchart' => [
        ['positions' => [
            'qb' => ['athletes' => [['displayName' => 'Josh Allen'], ['displayName' => 'Mitchell Trubisky']]],
            'wr1' => ['athletes' => [['displayName' => 'Khalil Shakir'], ['displayName' => ' '], ['displayName' => 'Josh Allen']]],
            'pr' => ['athletes' => [['displayName' => 'Return Man']]],
            'KR' => ['athletes' => [['displayName' => 'Kick Returner']]],
            'te' => 'not a block',
        ]],
        ['positions' => 'none'],
        ['positions' => [
            'wr2' => ['athletes' => [['displayName' => 'Keon Coleman'], ['displayName' => 'Mitchell Trubisky']]],
        ]],
    ]];

    expect(Injuries::parseDepthChart($payload))->toBe([
        'josh allen' => ['qb', 1],
        'mitchell trubisky' => ['qb', 2],
        'khalil shakir' => ['wr1', 1],
        'keon coleman' => ['wr2', 1],
    ]);
});

it('gives an empty depth chart for a bad payload', function () {
    expect(Injuries::parseDepthChart(null))->toBe([]);
});

it('classifies the injury status', function (string $status, string $kind) {
    expect(Injuries::statusKind($status))->toBe($kind);
})->with([
    ['Injured Reserve', 'ir'],
    ['IR', 'ir'],
    ['Out', 'out'],
    ['Doubtful', 'doubtful'],
    ['Questionable', 'questionable'],
    ['Day-To-Day', 'other'],
]);

it('rates the importance of an injured player', function (?array $depth, bool $hasChart, bool $basketball, array $expected) {
    expect(Injuries::importance($depth, $hasChart, $basketball))->toBe($expected);
})->with([
    'no chart' => [['qb', 1], false, false, ['importance' => null, 'role' => null]],
    'not listed' => [null, true, false, ['importance' => 'low', 'role' => 'not_listed']],
    'starting qb' => [['qb', 1], true, false, ['depth_position' => 'QB', 'depth' => 1, 'importance' => 'high', 'role' => 'starter']],
    'key starter' => [['lcb', 1], true, false, ['depth_position' => 'CB', 'depth' => 1, 'importance' => 'high', 'role' => 'starter']],
    'other starter' => [['mlb', 1], true, false, ['depth_position' => 'MLB', 'depth' => 1, 'importance' => 'medium', 'role' => 'starter']],
    'nba starter' => [['c', 1], true, true, ['depth_position' => 'C', 'depth' => 1, 'importance' => 'high', 'role' => 'starter']],
    'backup qb' => [['qb', 2], true, false, ['depth_position' => 'QB', 'depth' => 2, 'importance' => 'medium', 'role' => 'backup']],
    'nba backup' => [['pg', 2], true, true, ['depth_position' => 'PG', 'depth' => 2, 'importance' => 'medium', 'role' => 'backup']],
    'backup wr' => [['wr1', 2], true, false, ['depth_position' => 'WR', 'depth' => 2, 'importance' => 'low', 'role' => 'backup']],
    'third string' => [['qb', 3], true, false, ['depth_position' => 'QB', 'depth' => 3, 'importance' => 'low', 'role' => 'depth']],
]);

it('fills an injury row with defaults', function () {
    $row = Injuries::row(['name' => 'Josh Allen', 'starts' => 4]);

    expect($row)->toHaveCount(18)
        ->and($row['name'])->toBe('Josh Allen')
        ->and($row['starts'])->toBe(4)
        ->and($row['status_kind'])->toBe('other')
        ->and($row['importance'])->toBeNull()
        ->and($row['athlete_id'])->toBe('');
});

it('parses one team injury list, most important first', function () {
    $summary = ['injuries' => [
        ['team' => ['id' => '15'], 'injuries' => [['athlete' => ['displayName' => 'Other Team Guy']]]],
        ['team' => ['id' => '2'], 'injuries' => [
            ['status' => 'Questionable', 'athlete' => ['displayName' => 'Bench Guy', 'id' => '9']],
            [
                'status' => 'Out',
                'date' => '2026-11-27T20:00Z',
                'athlete' => ['displayName' => 'Josh Allen', 'id' => '3918298', 'position' => ['abbreviation' => 'QB', 'displayName' => 'Quarterback']],
                'details' => ['returnDate' => '2026-12-14T00:00Z', 'type' => 'Hand'],
            ],
            ['athlete' => ['shortName' => 'K. Shakir'], 'status' => 'Doubtful'],
            ['athlete' => ['id' => '77']],
            ['status' => 'Injured Reserve', 'athlete' => ['displayName' => 'Keon Coleman']],
        ]],
    ]];
    $chart = ['josh allen' => ['qb', 1], 'k. shakir' => ['wr1', 2], 'keon coleman' => ['wr2', 2]];

    $rows = Injuries::parse($summary, '2', $chart);

    expect(array_column($rows, 'name'))->toBe(['Josh Allen', 'Keon Coleman', 'K. Shakir', 'Bench Guy'])
        ->and($rows[0])->toBe(Injuries::row([
            'name' => 'Josh Allen',
            'position' => 'QB',
            'status' => 'Out',
            'status_kind' => 'out',
            'athlete_id' => '3918298',
            'position_name' => 'Quarterback',
            'report_date' => '2026-11-27',
            'return_date' => '2026-12-14',
            'injury_type' => 'Hand',
            'depth_position' => 'QB',
            'depth' => 1,
            'importance' => 'high',
            'role' => 'starter',
        ]))
        ->and($rows[1]['status_kind'])->toBe('ir')
        ->and($rows[2]['status_kind'])->toBe('doubtful')
        ->and($rows[3])->toMatchArray(['importance' => 'low', 'role' => 'not_listed', 'report_date' => null, 'return_date' => null]);
});

it('parses injuries with no depth chart', function () {
    $summary = ['injuries' => [['team' => ['id' => 2], 'injuries' => [['status' => 'Out', 'athlete' => ['displayName' => 'Jayson Tatum']]]]]];

    $rows = Injuries::parse($summary, '2', null, true);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['name' => 'Jayson Tatum', 'importance' => null, 'role' => null, 'status' => 'Out']);
});

it('sorts rows by importance then status', function () {
    $rows = [
        ['name' => 'a', 'importance' => null, 'status_kind' => 'out'],
        ['name' => 'b', 'importance' => 'low', 'status_kind' => 'out'],
        ['name' => 'c', 'importance' => 'high', 'status_kind' => 'questionable'],
        ['name' => 'd', 'importance' => 'high', 'status_kind' => 'ir'],
        ['name' => 'e', 'importance' => 'medium', 'status_kind' => 'other'],
    ];

    expect(array_column(Injuries::sort($rows), 'name'))->toBe(['d', 'c', 'e', 'b', 'a']);
});

it('reads who played from a player box score', function () {
    $summary = ['boxscore' => ['players' => [
        ['team' => ['id' => '2'], 'statistics' => [
            ['athletes' => [
                ['athlete' => ['id' => '10'], 'starter' => true, 'stats' => ['30']],
                ['athlete' => ['id' => '11'], 'stats' => ['5']],
                ['athlete' => ['id' => '12'], 'didNotPlay' => true, 'stats' => []],
                ['athlete' => ['id' => '13'], 'stats' => []],
                ['athlete' => [], 'stats' => ['1']],
            ]],
            ['athletes' => [['athlete' => ['id' => '10'], 'starter' => true]]],
        ]],
        ['team' => ['id' => '15'], 'statistics' => []],
    ]]];

    expect(Injuries::box($summary))->toBe([
        'played' => ['2' => ['10', '11'], '15' => []],
        'starters' => ['2' => ['10']],
        'athletes' => [],
    ]);
});

it('reads soccer rosters', function () {
    $summary = ['rosters' => [[
        'team' => ['id' => '359'],
        'roster' => [
            ['starter' => true, 'athlete' => ['id' => '1', 'displayName' => 'David Raya'], 'position' => ['abbreviation' => 'G', 'displayName' => 'Goalkeeper']],
            ['starter' => false, 'subbedIn' => true, 'athlete' => ['id' => '2', 'displayName' => 'Leandro Trossard', 'position' => ['abbreviation' => 'F', 'displayName' => 'Forward']]],
            ['starter' => false, 'subbedIn' => ['didSub' => true], 'athlete' => ['id' => '3']],
            ['starter' => false, 'subbedIn' => ['didSub' => false], 'athlete' => ['id' => '4', 'displayName' => 'Bench Keeper']],
            ['athlete' => ['displayName' => 'No Id']],
        ],
    ]]];

    expect(Injuries::box($summary))->toBe([
        'played' => ['359' => ['1', '2', '3']],
        'starters' => ['359' => ['1']],
        'athletes' => [
            '1' => ['David Raya', 'G', 'Goalkeeper'],
            '2' => ['Leandro Trossard', 'F', 'Forward'],
            '3' => ['3', '', ''],
            '4' => ['Bench Keeper', '', ''],
        ],
    ]);
});

it('gives a lineup only with eleven starters', function () {
    $full = array_map(fn (int $i) => ['starter' => true, 'athlete' => ['id' => (string) $i]], range(1, 11));
    $partial = array_map(fn (int $i) => ['starter' => true, 'athlete' => ['id' => (string) $i]], range(20, 29));
    $summary = ['rosters' => [
        ['team' => ['id' => '359'], 'roster' => $full],
        ['team' => ['id' => '360'], 'roster' => $partial],
    ]];

    expect(Injuries::lineups($summary))->toBe(['359' => array_map('strval', range(1, 11))]);
});

it('finds the regular starters of a soccer team', function () {
    $box = fn (array $ids, array $athletes = []) => ['played' => [], 'starters' => ['t' => $ids], 'athletes' => $athletes];
    $games = [
        ['event_id' => 'g1'], ['event_id' => 'none'], ['event_id' => 'g2'], ['event_id' => 'g3'],
        ['event_id' => 'g4'], ['event_id' => 'g5'], ['event_id' => 'g6'],
    ];
    $boxes = [
        'g1' => $box(['a', 'b', 'c'], ['a' => ['Zed', 'D', 'Defender'], 'b' => ['Amy', 'M', 'Midfielder']]),
        'g2' => $box(['a', 'b', 'c']),
        'g3' => $box(['a', 'b'], ['a' => ['Ignored Name', 'X', 'X']]),
        'g4' => $box(['a', 'd']),
        'g5' => ['played' => [], 'starters' => [], 'athletes' => []],
        'g6' => $box(['b', 'c', 'd']),
    ];

    expect(Injuries::regulars('t', $games, $boxes))->toBe([
        ['athlete_id' => 'a', 'name' => 'Zed', 'position' => 'D', 'position_name' => 'Defender', 'starts' => 4, 'games' => 5],
        ['athlete_id' => 'b', 'name' => 'Amy', 'position' => 'M', 'position_name' => 'Midfielder', 'starts' => 3, 'games' => 5],
    ]);
});

it('falls back to the id when a regular has no name', function () {
    $boxes = array_fill_keys(['g1', 'g2', 'g3'], ['played' => [], 'starters' => ['t' => ['99']], 'athletes' => []]);
    $games = [['event_id' => 'g1'], ['event_id' => 'g2'], ['event_id' => 'g3']];

    expect(Injuries::regulars('t', $games, $boxes))->toBe([
        ['athlete_id' => '99', 'name' => '99', 'position' => '', 'position_name' => '', 'starts' => 3, 'games' => 3],
    ]);
});

it('lists regular starters missing from the lineup', function () {
    $regulars = [
        ['athlete_id' => '1', 'name' => 'In Lineup', 'position' => 'G', 'position_name' => 'Goalkeeper', 'starts' => 5, 'games' => 5],
        ['athlete_id' => '2', 'name' => 'Three Starts', 'position' => 'D', 'position_name' => 'Defender', 'starts' => 3, 'games' => 5],
        ['athlete_id' => '3', 'name' => 'Four Starts', 'position' => 'F', 'position_name' => 'Forward', 'starts' => 4, 'games' => 5],
    ];

    $rows = Injuries::soccerAbsences($regulars, ['1']);

    expect(array_column($rows, 'name'))->toBe(['Four Starts', 'Three Starts'])
        ->and($rows[0])->toBe(Injuries::row([
            'name' => 'Four Starts',
            'position' => 'F',
            'position_name' => 'Forward',
            'status' => 'Not in the starting lineup',
            'status_kind' => 'other',
            'importance' => 'high',
            'role' => 'starter',
            'athlete_id' => '3',
            'starts' => 4,
        ]))
        ->and($rows[1]['importance'])->toBe('medium');
});

it('adds the last game played and the record without the player', function () {
    $injuries = [
        Injuries::row(['name' => 'Played Last', 'athlete_id' => '1']),
        Injuries::row(['name' => 'Out Two', 'athlete_id' => '2']),
        Injuries::row(['name' => 'Never Seen', 'athlete_id' => '3']),
        Injuries::row(['name' => 'No Id']),
    ];
    $games = [
        ['day' => '2026-11-29', 'own' => 1, 'opp' => 1, 'event_id' => 'g1'],
        ['day' => '2026-11-22', 'own' => 0, 'opp' => 2, 'event_id' => 'none'],
        ['day' => '2026-11-15', 'own' => 3, 'opp' => 0, 'event_id' => 'g2'],
        ['day' => '2026-11-08', 'own' => 2, 'opp' => 1, 'event_id' => 'g3'],
    ];
    $boxes = [
        'g1' => ['played' => ['t' => ['1', '']]],
        'g2' => ['played' => ['t' => ['1']]],
        'g3' => ['played' => ['t' => ['1', '2']]],
    ];

    $rows = Injuries::addAbsences($injuries, 't', $games, $boxes, true);

    expect($rows[0])->toMatchArray(['tracked' => true, 'last_played' => '2026-11-29', 'games_missed' => 0, 'record_without' => null])
        ->and($rows[1])->toMatchArray(['tracked' => true, 'last_played' => '2026-11-08', 'games_missed' => 2, 'record_without' => '1-1-0'])
        ->and($rows[2])->toMatchArray(['tracked' => false, 'last_played' => null, 'games_missed' => null])
        ->and($rows[3]['tracked'])->toBeFalse();
});

it('tracks nobody for a team with no box scores', function () {
    $rows = Injuries::addAbsences([Injuries::row(['athlete_id' => '1'])], 'x', [['day' => '2026-11-29', 'own' => 1, 'opp' => 0, 'event_id' => 'g1']], []);

    expect($rows[0]['tracked'])->toBeFalse();
});

it('takes a regular position from a game he started, not a bench game', function () {
    $box = fn (array $ids, array $athletes) => ['played' => [], 'starters' => ['t' => $ids], 'athletes' => $athletes];
    $games = [['event_id' => 'g1'], ['event_id' => 'g2'], ['event_id' => 'g3'], ['event_id' => 'g4']];
    $boxes = [
        // Newest game: he came off the bench, so ESPN lists him as SUB.
        'g1' => $box([], ['k' => ['Konsa', 'SUB', 'Substitute']]),
        'g2' => $box(['k'], ['k' => ['Konsa', 'CD-R', 'Center Right Defender']]),
        'g3' => $box(['k'], ['k' => ['Konsa', 'CD-R', 'Center Right Defender']]),
        'g4' => $box(['k'], []),
    ];

    expect(Injuries::regulars('t', $games, $boxes))->toBe([
        ['athlete_id' => 'k', 'name' => 'Konsa', 'position' => 'CD-R', 'position_name' => 'Center Right Defender', 'starts' => 3, 'games' => 4],
    ]);
});
