<?php

namespace Tests\Feature\Analysis;

use App\Models\Game;
use App\Models\TeamRating;

/**
 * Small hand-written ESPN payloads for the Analysis Center feature tests.
 */
final class EspnFixtures
{
    public const SITE = 'https://site.api.espn.com/apis/site/v2/sports';

    public const FALLBACK = 'https://site.web.api.espn.com/apis/site/v2/sports';

    public const STANDINGS = 'https://site.api.espn.com/apis/v2/sports';

    /**
     * One competitor of a scoreboard event.
     *
     * @param  array<string, string>  $records  type => summary (total, home, road)
     * @param  list<int>  $linescores
     * @return array<string, mixed>
     */
    public static function competitor(string $id, string $abbr, string $homeAway, ?int $score = null, array $records = [], array $linescores = []): array
    {
        $row = [
            'homeAway' => $homeAway,
            'team' => ['id' => $id, 'abbreviation' => $abbr, 'displayName' => "{$abbr} Team"],
            'records' => array_map(
                fn (string $type, string $summary) => ['type' => $type, 'summary' => $summary],
                array_keys($records),
                array_values($records),
            ),
            'linescores' => array_map(fn (int $v) => ['value' => $v], $linescores),
        ];
        if ($score !== null) {
            $row['score'] = (string) $score;
        }

        return $row;
    }

    /**
     * One scoreboard event.
     *
     * @param  array<string, mixed>  $home
     * @param  array<string, mixed>  $away
     * @param  array<string, mixed>  $extra  merged into the competition
     * @return array<string, mixed>
     */
    public static function event(string $id, string $date, array $home, array $away, bool $completed = false, array $extra = []): array
    {
        return [
            'id' => $id,
            'date' => $date,
            'competitions' => [array_merge([
                'date' => $date,
                'neutralSite' => false,
                'venue' => ['fullName' => 'Big Stadium', 'indoor' => false],
                'status' => ['type' => ['state' => $completed ? 'post' : 'pre', 'completed' => $completed]],
                'broadcasts' => [['names' => ['CBS']]],
                'competitors' => [$home, $away],
            ], $extra)],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    public static function scoreboard(array $events, int $year = 2026, int $type = 2, ?int $week = null): array
    {
        $out = ['season' => ['year' => $year, 'type' => $type], 'events' => $events];
        if ($week !== null) {
            $out['week'] = ['number' => $week];
        }

        return $out;
    }

    /**
     * A summary with an injury report (football / basketball / hockey).
     *
     * @param  array<string, list<array{0: string, 1: string, 2: string}>>  $injuries  team id => [[athlete id, name, status]]
     * @param  array<string, mixed>|null  $weather
     * @return array<string, mixed>
     */
    public static function summary(array $injuries = [], ?array $weather = null): array
    {
        $out = [
            'injuries' => array_map(fn (string $team, array $rows) => [
                'team' => ['id' => $team],
                'injuries' => array_map(fn (array $r) => [
                    'status' => $r[2],
                    'date' => '2026-12-01T12:00Z',
                    'athlete' => [
                        'id' => $r[0],
                        'displayName' => $r[1],
                        'position' => ['abbreviation' => 'QB', 'displayName' => 'Quarterback'],
                    ],
                    'details' => ['type' => 'Knee', 'returnDate' => '2026-12-20'],
                ], $rows),
            ], array_keys($injuries), array_values($injuries)),
            // Left out of the cache by trimSummary.
            'news' => ['big' => 'payload'],
        ];
        if ($weather !== null) {
            $out['gameInfo'] = ['weather' => $weather];
        }

        return $out;
    }

    /**
     * A soccer summary with "rosters".
     *
     * @param  array<string, array{starters: list<string>, subs?: list<string>}>  $teams  team id => athlete ids
     * @return array<string, mixed>
     */
    public static function soccerSummary(array $teams): array
    {
        $rosters = [];
        foreach ($teams as $team => $lists) {
            $roster = [];
            foreach ($lists['starters'] as $id) {
                $roster[] = [
                    'starter' => true,
                    'athlete' => ['id' => $id, 'displayName' => "Player {$id}"],
                    'position' => ['abbreviation' => 'M', 'displayName' => 'Midfielder'],
                ];
            }
            foreach ($lists['subs'] ?? [] as $id) {
                $roster[] = [
                    'starter' => false,
                    'subbedIn' => ['didSub' => true],
                    'athlete' => ['id' => $id, 'displayName' => "Player {$id}"],
                ];
            }
            $rosters[] = ['team' => ['id' => (string) $team], 'roster' => $roster];
        }

        return ['rosters' => $rosters];
    }

    /**
     * A basketball / football box score.
     *
     * @param  array<string, list<array{0: string, 1: bool}>>  $teams  team id => [[athlete id, starter]]
     * @return array<string, mixed>
     */
    public static function boxscore(array $teams): array
    {
        return ['boxscore' => ['players' => array_map(fn (string $team, array $rows) => [
            'team' => ['id' => $team],
            'statistics' => [[
                'athletes' => array_map(fn (array $r) => [
                    'athlete' => ['id' => $r[0]],
                    'starter' => $r[1],
                    'stats' => ['10'],
                ], $rows),
            ]],
        ], array_keys($teams), array_values($teams))]];
    }

    /**
     * @param  array<string, list<string>>  $positions  slot => names, best first
     * @return array<string, mixed>
     */
    public static function depthChart(array $positions): array
    {
        return ['depthchart' => [[
            'positions' => array_map(fn (array $names) => [
                'athletes' => array_map(fn (string $n) => ['displayName' => $n], $names),
            ], $positions),
        ]]];
    }

    /**
     * Seeds-style standings (NFL / NBA / NHL): one conference, one division.
     *
     * @param  array<string, string>  $records  team id => "W-L"
     * @return array<string, mixed>
     */
    public static function standings(array $records, string $conference = 'AFC', ?string $division = 'AFC East'): array
    {
        $entries = [];
        $seed = 1;
        foreach ($records as $team => $record) {
            $entries[] = [
                'team' => ['id' => (string) $team],
                'stats' => [
                    ['name' => 'overall', 'summary' => $record],
                    ['name' => 'playoffSeed', 'value' => $seed++],
                ],
            ];
        }
        $node = ['name' => $division ?? $conference, 'standings' => ['entries' => $entries]];

        return ['name' => 'League', 'children' => [
            $division === null ? $node : ['name' => $conference, 'children' => [$node]],
        ]];
    }

    /**
     * A soccer table.
     *
     * @param  array<string, array{0: int, 1: int, 2: int, 3?: string}>  $rows  team id => [wins, draws, losses, note]
     * @return array<string, mixed>
     */
    public static function table(array $rows): array
    {
        $entries = [];
        $rank = 1;
        foreach ($rows as $team => $r) {
            $entry = [
                'team' => ['id' => (string) $team],
                'stats' => [
                    ['name' => 'wins', 'value' => $r[0]],
                    ['name' => 'ties', 'value' => $r[1]],
                    ['name' => 'losses', 'value' => $r[2]],
                    ['name' => 'points', 'value' => 3 * $r[0] + $r[1]],
                    ['name' => 'rank', 'value' => $rank++],
                ],
            ];
            if (isset($r[3])) {
                $entry['note'] = ['description' => $r[3]];
            }
            $entries[] = $entry;
        }

        return ['name' => 'Premier League', 'children' => [
            ['name' => 'Premier League', 'standings' => ['entries' => $entries]],
        ]];
    }

    /**
     * Store one finished game. The period lines default to [score, 0].
     *
     * @param  list<int>|null  $homePeriods
     * @param  list<int>|null  $awayPeriods
     */
    public static function game(string $sport, string $espnId, int $season, string $day, string $homeId, string $awayId, int $homeScore, int $awayScore, ?array $homePeriods = null, ?array $awayPeriods = null): Game
    {
        return Game::query()->create([
            'sport' => $sport,
            'espn_id' => $espnId,
            'season' => $season,
            'day' => $day,
            'home_id' => $homeId,
            'away_id' => $awayId,
            'home_abbr' => "T{$homeId}",
            'away_abbr' => "T{$awayId}",
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'neutral' => false,
            'home_periods' => $homePeriods ?? [$homeScore, 0],
            'away_periods' => $awayPeriods ?? [$awayScore, 0],
        ]);
    }

    public static function rating(string $sport, string $team, int $rank, int $rated = 32): TeamRating
    {
        return TeamRating::query()->create([
            'sport' => $sport,
            'team_id' => $team,
            'rating' => 1600 - $rank,
            'games' => 10,
            'rank' => $rank,
            'rated_teams' => $rated,
        ]);
    }
}
