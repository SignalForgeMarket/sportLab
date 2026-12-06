<?php

use App\Analysis\Stakes\Standings;

it('reads a record', function (mixed $value, ?array $expected) {
    expect(Standings::record($value))->toBe($expected);
})->with([
    ['10-2', [10, 2]],
    ['7-3-1', [7, 3, 1]],
    ['17-8-3, 37 PTS', [17, 8, 3]],
    [' 4 - 5 ', [4, 5]],
    ['10', null],
    ['1-2-3-4', null],
    ['a-b', null],
    ['', null],
    [null, null],
    [['10-2'], null],
]);

it('reads conferences, divisions and stats from the standings', function () {
    $payload = [
        'name' => 'NFL',
        'children' => [
            [
                'name' => 'AFC',
                'children' => [
                    ['name' => 'AFC East', 'standings' => ['entries' => [
                        ['team' => ['id' => '1'], 'stats' => [
                            ['name' => 'wins', 'value' => 10],
                            ['name' => 'losses', 'value' => 4],
                            ['name' => 'ties', 'value' => 1],
                            ['name' => 'wins', 'value' => 99], // repeated split: ignored
                            ['name' => 'playoffSeed', 'displayValue' => '2'],
                        ]],
                        ['team' => ['id' => 2], 'stats' => [
                            ['name' => 'overall', 'summary' => '7-8'],
                            ['name' => 'overall', 'summary' => '1-1'],
                            ['name' => 'playoffSeed', 'value' => 0],
                        ]],
                        ['team' => ['abbreviation' => 'NOID'], 'stats' => []],
                        'not an entry',
                        ['team' => ['id' => '3'], 'stats' => [['name' => 'wins', 'value' => 3]]],
                    ]]],
                    'junk',
                ],
            ],
            ['abbreviation' => 'NFC', 'standings' => ['entries' => [
                ['team' => ['id' => '4'], 'stats' => [
                    ['name' => 'overall', 'displayValue' => '5-5'],
                    ['type' => 'vsconf', 'summary' => '3-2'],
                    ['type' => 'vsconf', 'summary' => '9-9'],
                    ['name' => 'points', 'value' => '33'],
                    ['name' => 'rank', 'value' => 4],
                    ['value' => 1],
                    ['name' => 'x', 'value' => 'n/a'],
                ], 'note' => ['description' => ' Wild card ']],
            ]]],
        ],
    ];

    $table = Standings::parse($payload);

    expect(array_keys($table))->toBe([1, 2, 4])
        ->and($table['1']->group)->toBe('AFC')
        ->and($table['1']->division)->toBe('AFC East')
        ->and([$table['1']->wins, $table['1']->losses, $table['1']->ties])->toBe([10, 4, 1])
        ->and($table['1']->seed)->toBe(2)
        ->and($table['1']->conference)->toBeNull()
        ->and($table['1']->points)->toBeNull()
        ->and($table['2']->teamId)->toBe('2')
        ->and([$table['2']->wins, $table['2']->losses, $table['2']->ties])->toBe([7, 8, 0])
        ->and($table['2']->seed)->toBeNull()
        ->and($table['4']->group)->toBe('NFC')
        ->and($table['4']->division)->toBeNull()
        ->and($table['4']->conference)->toBe([3, 2])
        ->and($table['4']->points)->toBe(33)
        ->and($table['4']->rank)->toBe(4)
        ->and($table['4']->note)->toBe('Wild card');
});

it('reads a soccer table from the separate stats, not the overall record', function () {
    $payload = ['children' => [['name' => 'Premier League', 'standings' => ['entries' => [
        ['team' => ['id' => '10'], 'stats' => [
            ['name' => 'overall', 'summary' => '8-2-1'],
            ['name' => 'wins', 'value' => 8],
            ['name' => 'ties', 'value' => 2],
            ['name' => 'losses', 'value' => 1],
            ['name' => 'points', 'value' => 26],
        ]],
        ['team' => ['id' => '11'], 'stats' => [['name' => 'overall', 'summary' => '1-1-1']]],
    ]]]]];

    $table = Standings::parse($payload, true);

    expect(array_keys($table))->toBe([10])
        ->and([$table['10']->wins, $table['10']->losses, $table['10']->ties])->toBe([8, 1, 2])
        ->and($table['10']->points)->toBe(26)
        ->and($table['10']->group)->toBe('Premier League');
});

it('reads nothing from a payload that is not standings', function () {
    expect(Standings::parse(null))->toBe([])
        ->and(Standings::parse('x'))->toBe([])
        ->and(Standings::parse(['children' => 'no']))->toBe([]);
});

it('puts entries at the root in a group named after the root', function () {
    $table = Standings::parse(['standings' => ['entries' => [
        ['team' => ['id' => '1'], 'stats' => [['name' => 'overall', 'summary' => '1-0']]],
    ]]]);

    expect($table['1']->group)->toBe('')
        ->and($table['1']->division)->toBeNull();
});
