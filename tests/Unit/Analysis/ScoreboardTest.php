<?php

use App\Analysis\League;
use App\Analysis\Scoreboard;

function scoreboardTestSide(string $where, string $id, string $abbr, mixed $score, array $extra = []): array
{
    return ['homeAway' => $where, 'team' => ['id' => $id, 'abbreviation' => $abbr], 'score' => $score] + $extra;
}

function scoreboardTestEvent(string $id, array $competitors, array $comp = [], array $event = []): array
{
    return array_replace(['id' => $id, 'date' => '2026-11-30T01:20Z', 'competitions' => [
        ['status' => ['type' => ['completed' => true, 'state' => 'post']], 'competitors' => $competitors] + $comp,
    ]], $event);
}

it('reads the games of a weekly scoreboard', function () {
    $payload = [
        'season' => ['year' => 2026, 'type' => 2],
        'week' => ['number' => 13],
        'day' => ['date' => '2026-11-29'],
        'events' => [
            [
                'id' => '401',
                'date' => '2026-11-29T18:00Z',
                'competitions' => [[
                    'neutralSite' => true,
                    'venue' => ['fullName' => 'Highmark Stadium', 'indoor' => false],
                    'status' => ['type' => ['state' => 'in']],
                    'broadcasts' => [['names' => []], ['names' => ['CBS', 'NFL+']]],
                    'competitors' => [
                        [
                            'homeAway' => 'home',
                            'team' => ['id' => '2', 'abbreviation' => 'BUF', 'displayName' => 'Buffalo Bills'],
                            'records' => [
                                ['type' => 'total', 'summary' => '9-2'],
                                ['type' => 'Home', 'displayValue' => '5-0'],
                                ['type' => 'road', 'summary' => '4-2'],
                                ['type' => '', 'summary' => '1-1'],
                                ['type' => 'vsconf', 'summary' => null],
                            ],
                        ],
                        [
                            'homeAway' => 'away',
                            'team' => ['id' => '15', 'name' => 'Dolphins'],
                            'record' => [['type' => 'away', 'summary' => '2-4']],
                        ],
                        ['homeAway' => 'neutral', 'team' => ['id' => '99']],
                    ],
                ]],
            ],
        ],
    ];

    expect(Scoreboard::games($payload))->toBe([
        'games' => [[
            'espn_id' => '401',
            'start_time' => '2026-11-29T18:00Z',
            'venue' => 'Highmark Stadium',
            'broadcast' => 'CBS',
            'state' => 'in',
            'neutral' => true,
            'indoor' => false,
            'home' => ['id' => '2', 'abbr' => 'BUF', 'name' => 'Buffalo Bills', 'location' => '', 'record' => '9-2', 'home_record' => '5-0', 'road_record' => '4-2'],
            'away' => ['id' => '15', 'abbr' => '15', 'name' => 'Dolphins', 'location' => '', 'record' => '', 'home_record' => '', 'road_record' => '2-4'],
        ]],
        'meta' => ['season_year' => 2026, 'season_type' => 2, 'week' => 13, 'date' => '2026-11-29'],
    ]);
});

it('reads the season from the league of a daily scoreboard', function () {
    $payload = [
        'leagues' => [['season' => ['year' => '2027', 'type' => ['type' => 2]]]],
        'events' => [
            'not an event',
            ['id' => '1', 'competitions' => []],
            ['id' => '2', 'competitions' => [['competitors' => [
                ['homeAway' => 'home', 'team' => ['id' => '13']],
                ['homeAway' => 'away', 'team' => ['abbreviation' => 'NOID']],
            ]]]],
            ['id' => '3', 'competitions' => [[
                'broadcast' => 'ESPN',
                'venue' => ['indoor' => true],
                'competitors' => [
                    ['homeAway' => 'home', 'team' => ['id' => '13', 'abbreviation' => 'LAL']],
                    ['homeAway' => 'away', 'team' => ['id' => '2', 'abbreviation' => 'BOS', 'displayName' => 'Boston Celtics']],
                ],
            ]]],
        ],
    ];

    $board = Scoreboard::games($payload);

    expect($board['meta'])->toBe(['season_year' => 2027, 'season_type' => 2, 'week' => null, 'date' => null])
        ->and($board['games'])->toHaveCount(1)
        ->and($board['games'][0])->toMatchArray([
            'espn_id' => '3',
            'start_time' => null,
            'venue' => null,
            'broadcast' => 'ESPN',
            'state' => 'pre',
            'neutral' => false,
            'indoor' => true,
        ])
        ->and($board['games'][0]['home']['name'])->toBe('LAL')
        ->and($board['games'][0]['away']['name'])->toBe('Boston Celtics');
});

it('reads an empty payload', function () {
    expect(Scoreboard::games(null))->toBe([
        'games' => [],
        'meta' => ['season_year' => null, 'season_type' => null, 'week' => null, 'date' => null],
    ]);
});

it('reads finished games for the history', function () {
    $payload = ['events' => [
        scoreboardTestEvent('10', [
            scoreboardTestSide('home', '2', 'BUF', '24', ['linescores' => [['value' => 7], ['value' => 10], ['value' => 0], ['value' => 7]]]),
            scoreboardTestSide('away', '15', 'MIA', ['value' => 17.0, 'displayValue' => '17']),
        ], ['neutralSite' => true]),
        ['id' => '11', 'competitions' => [['status' => ['type' => ['completed' => false]]]]],
        scoreboardTestEvent('12', [
            scoreboardTestSide('home', '2', 'BUF', '20'),
            ['homeAway' => 'away', 'team' => ['abbreviation' => 'X'], 'score' => '3'],
            scoreboardTestSide('away', '3', 'NE', null),
            scoreboardTestSide('neutral', '4', 'NYJ', '3'),
        ]),
        scoreboardTestEvent('13', [
            scoreboardTestSide('home', '2', 'BUF', '20'),
            scoreboardTestSide('away', '3', 'NE', '13'),
        ], ['date' => '2026-12-07T18:00Z'], ['date' => null]),
        scoreboardTestEvent('14', [
            scoreboardTestSide('home', '2', 'BUF', '20'),
            scoreboardTestSide('away', '3', 'NE', '13'),
        ], [], ['date' => 'garbage date']),
        scoreboardTestEvent('15', [
            ['homeAway' => 'home', 'team' => ['id' => '7'], 'score' => 3],
            scoreboardTestSide('away', '3', 'NE', 0),
        ]),
    ]];

    expect(Scoreboard::results($payload, League::get('football/nfl')))->toBe([
        [
            'espn_id' => '10', 'day' => '2026-11-29', 'home_id' => '2', 'away_id' => '15',
            'home_abbr' => 'BUF', 'away_abbr' => 'MIA', 'home_score' => 24, 'away_score' => 17,
            'neutral' => true, 'home_periods' => [7, 10, 0, 7], 'away_periods' => [],
        ],
        [
            'espn_id' => '13', 'day' => '2026-12-07', 'home_id' => '2', 'away_id' => '3',
            'home_abbr' => 'BUF', 'away_abbr' => 'NE', 'home_score' => 20, 'away_score' => 13,
            'neutral' => false, 'home_periods' => [], 'away_periods' => [],
        ],
        [
            'espn_id' => '15', 'day' => '2026-11-29', 'home_id' => '7', 'away_id' => '3',
            'home_abbr' => '', 'away_abbr' => 'NE', 'home_score' => 3, 'away_score' => 0,
            'neutral' => false, 'home_periods' => [], 'away_periods' => [],
        ],
    ]);
});

it('drops the NFL pro bowl', function () {
    $payload = ['events' => [scoreboardTestEvent('1', [
        scoreboardTestSide('home', '31', 'AFC', 30),
        scoreboardTestSide('away', '32', 'NFC', 20),
    ])]];

    expect(Scoreboard::results($payload, League::get('football/nfl')))->toBe([]);
});

it('drops an NBA all-star game but keeps real NBA games', function () {
    $allStar = scoreboardTestEvent('1', [scoreboardTestSide('home', '50', 'LEB', 150), scoreboardTestSide('away', '51', 'GIA', 140)]);
    $real = scoreboardTestEvent('2', [scoreboardTestSide('home', '13', 'LAL', 110), scoreboardTestSide('away', '2', 'BOS', 104)]);
    $payload = ['events' => [$allStar, $real]];

    expect(array_column(Scoreboard::results($payload, League::get('basketball/nba')), 'espn_id'))->toBe(['2'])
        ->and(array_column(Scoreboard::results($payload, League::get('hockey/nhl')), 'espn_id'))->toBe(['1', '2']);
});

it('splits soccer goals into halves', function () {
    $payload = ['events' => [scoreboardTestEvent('700', [
        scoreboardTestSide('home', '359', 'ARS', 2, ['linescores' => [['value' => 9]]]),
        scoreboardTestSide('away', '360', 'MUN', 1),
    ], ['details' => [
        ['scoringPlay' => true, 'clock' => ['value' => 600, 'displayValue' => "10'"], 'team' => ['id' => '359']],
        ['scoringPlay' => true, 'clock' => ['value' => 3000, 'displayValue' => "50'"], 'team' => ['id' => '360']],
        ['scoringPlay' => true, 'clock' => ['value' => 5500, 'displayValue' => "90'+2'"], 'team' => ['id' => '359']],
    ]])]];

    $rows = Scoreboard::results($payload, League::get('soccer/eng.1'));

    expect($rows[0]['home_periods'])->toBe([1, 1])
        ->and($rows[0]['away_periods'])->toBe([0, 1]);
});

it('reads period lines', function (mixed $linescores, array $expected) {
    expect(Scoreboard::periods($linescores))->toBe($expected);
})->with([
    'values' => [[['value' => 7.0], ['value' => '3']], [7, 3]],
    'missing value' => [[['value' => 7], ['displayValue' => '3']], []],
    'not a list' => [['a' => ['value' => 1]], []],
    'not an array' => ['7', []],
]);

it('counts stoppage time goals in the right half', function () {
    $comp = ['details' => [
        ['scoringPlay' => true, 'clock' => ['value' => 2820, 'displayValue' => "45'+2'"], 'team' => ['id' => 'h']],
        ['scoringPlay' => true, 'clock' => ['value' => 5580, 'displayValue' => "90'+3'"], 'team' => ['id' => 'a']],
        ['scoringPlay' => false, 'clock' => ['value' => 100], 'team' => ['id' => 'h']],
        ['scoringPlay' => true, 'shootout' => true, 'clock' => ['value' => 7300], 'team' => ['id' => 'h']],
        ['scoringPlay' => true, 'clock' => ['value' => 1000], 'team' => ['id' => 'other']],
        'junk',
    ]];

    expect(Scoreboard::soccerHalves($comp, 'h', 'a', 1, 1))->toBe([[1, 0], [0, 1]]);
});

it('gives no halves when extra time was played', function () {
    $comp = ['details' => [
        ['scoringPlay' => true, 'clock' => ['value' => 6300, 'displayValue' => "105'"], 'team' => ['id' => 'h']],
    ]];

    expect(Scoreboard::soccerHalves($comp, 'h', 'a', 1, 0))->toBe([[], []]);
});

it('gives no halves when goals do not add up', function () {
    expect(Scoreboard::soccerHalves(['details' => []], 'h', 'a', 2, 0))->toBe([[], []])
        ->and(Scoreboard::soccerHalves([], 'h', 'a', 0, 0))->toBe([[0, 0], [0, 0]]);
});
