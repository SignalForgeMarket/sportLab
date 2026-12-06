<?php

namespace App\Analysis;

use App\Analysis\Support\Day;
use App\Analysis\Support\Json;

/**
 * Injuries and their importance.
 *
 * Football, NBA, NHL and college basketball read ESPN's injury report. The
 * importance is a rule on the ESPN depth chart: in football a starting
 * quarterback, or a starter at a key position (running back, receiver, tight
 * end, tackle, edge rusher, cornerback), is high; another starter or the
 * second quarterback is medium; the rest is low. In the NBA a starter is high
 * and the second player at a position is medium. A league without a depth
 * chart has an unknown importance (null).
 *
 * ESPN publishes no injury report for soccer. There, a "regular starter" is a
 * player who started at least 3 of the team's last 5 games; once ESPN shows
 * the lineup, each regular starter missing from it is listed (4 or 5 starts:
 * high, 3 starts: medium).
 */
final class Injuries
{
    /** Football positions (digits and side letters removed) where a starter is a key player. */
    private const KEY_POSITIONS = ['rb', 'wr', 'te', 'lt', 'rt', 'de', 'cb', 'edge'];

    /** Return and holder slots list regular players a second time. */
    private const SKIPPED_SLOTS = ['h', 'pr', 'kr', 'ls'];

    private const STATUS_ORDER = ['out', 'ir', 'doubtful', 'questionable', 'other'];

    private const IMPORTANCE_ORDER = ['high' => 0, 'medium' => 1, 'low' => 2];

    /** Starts in the last games that make a soccer player a regular starter. */
    public const REGULAR_STARTS = 3;

    public const REGULAR_WINDOW = 5;

    /** "wr1" -> "wr"; "lde" / "rde" -> "de"; "lcb" -> "cb". */
    public static function positionKey(string $key): string
    {
        $base = (string) preg_replace('/\d+$/', '', strtolower($key));
        if (strlen($base) === 3 && in_array($base[0], ['l', 'r'], true) && in_array(substr($base, 1), ['de', 'cb', 'dt'], true)) {
            return substr($base, 1);
        }

        return $base;
    }

    /**
     * Each player's lower-case name => [position key, depth]. The best
     * (lowest) depth wins when a player is listed at several positions.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function parseDepthChart(mixed $payload): array
    {
        $out = [];
        foreach (Json::list(Json::obj($payload)['depthchart'] ?? null) as $chart) {
            $positions = Json::obj($chart)['positions'] ?? null;
            if (! is_array($positions)) {
                continue;
            }
            foreach ($positions as $key => $block) {
                if (in_array(strtolower((string) $key), self::SKIPPED_SLOTS, true) || ! is_array($block)) {
                    continue;
                }
                foreach (Json::list($block['athletes'] ?? null) as $index => $athlete) {
                    $name = Json::text(Json::obj($athlete)['displayName'] ?? null);
                    if ($name === null) {
                        continue;
                    }
                    $depth = $index + 1;
                    $name = mb_strtolower($name);
                    if (! isset($out[$name]) || $depth < $out[$name][1]) {
                        $out[$name] = [(string) $key, $depth];
                    }
                }
            }
        }

        return $out;
    }

    public static function statusKind(string $status): string
    {
        $low = strtolower($status);
        if (str_contains($low, 'reserve') || $low === 'ir') {
            return 'ir';
        }
        foreach (['out', 'doubtful', 'questionable'] as $kind) {
            if (str_contains($low, $kind)) {
                return $kind;
            }
        }

        return 'other';
    }

    /**
     * The importance and role of one injured player from the depth chart.
     *
     * @param  array{0: string, 1: int}|null  $depth
     * @return array{importance: ?string, role: ?string, depth_position?: string, depth?: int}
     */
    public static function importance(?array $depth, bool $hasChart, bool $basketball): array
    {
        if (! $hasChart) {
            return ['importance' => null, 'role' => null];
        }
        if ($depth === null) {
            return ['importance' => 'low', 'role' => 'not_listed'];
        }
        [$key, $rank] = $depth;
        $pos = self::positionKey($key);
        $base = ['depth_position' => strtoupper($pos), 'depth' => $rank];
        if ($rank === 1) {
            $key = $basketball || $pos === 'qb' || in_array($pos, self::KEY_POSITIONS, true);

            return $base + ['importance' => $key ? 'high' : 'medium', 'role' => 'starter'];
        }
        if ($rank === 2) {
            return $base + ['importance' => $basketball || $pos === 'qb' ? 'medium' : 'low', 'role' => 'backup'];
        }

        return $base + ['importance' => 'low', 'role' => 'depth'];
    }

    /**
     * An empty injury row with every field the page reads.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function row(array $values): array
    {
        return array_merge([
            'name' => '',
            'position' => '',
            'status' => '',
            'status_kind' => 'other',
            'importance' => null,
            'role' => null,
            'depth_position' => null,
            'depth' => null,
            'athlete_id' => '',
            'position_name' => '',
            'report_date' => null,
            'return_date' => null,
            'injury_type' => null,
            'tracked' => null,
            'last_played' => null,
            'games_missed' => null,
            'record_without' => null,
            'starts' => null,
        ], $values);
    }

    /**
     * One team's injury list from the game summary, most important first,
     * then the most serious status.
     *
     * @param  array<string, array{0: string, 1: int}>|null  $chart
     * @return list<array<string, mixed>>
     */
    public static function parse(mixed $summary, string $teamId, ?array $chart, bool $basketball = false): array
    {
        $rows = [];
        foreach (Json::list(Json::obj($summary)['injuries'] ?? null) as $block) {
            $block = Json::obj($block);
            if ((string) Json::text(Json::obj($block['team'] ?? null)['id'] ?? null) !== $teamId) {
                continue;
            }
            foreach (Json::list($block['injuries'] ?? null) as $row) {
                $row = Json::obj($row);
                $athlete = Json::obj($row['athlete'] ?? null);
                $name = Json::text($athlete['displayName'] ?? null) ?? Json::text($athlete['shortName'] ?? null);
                if ($name === null) {
                    continue;
                }
                $position = Json::obj($athlete['position'] ?? null);
                $details = Json::obj($row['details'] ?? null);
                $status = Json::text($row['status'] ?? null) ?? '';
                $back = Json::text($details['returnDate'] ?? null);
                $rows[] = self::row([
                    'name' => $name,
                    'position' => Json::text($position['abbreviation'] ?? null) ?? '',
                    'status' => $status,
                    'status_kind' => self::statusKind($status),
                    'athlete_id' => Json::text($athlete['id'] ?? null) ?? '',
                    'position_name' => Json::text($position['displayName'] ?? null) ?? '',
                    'report_date' => Day::iso(Day::parse(Json::text($row['date'] ?? null))),
                    'return_date' => $back === null ? null : Day::iso(Day::parse(substr($back, 0, 10))),
                    'injury_type' => Json::text($details['type'] ?? null),
                    ...self::importance($chart[mb_strtolower($name)] ?? null, $chart !== null, $basketball),
                ]);
            }
        }

        return self::sort($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function sort(array $rows): array
    {
        usort($rows, function (array $a, array $b) {
            $ia = self::IMPORTANCE_ORDER[$a['importance'] ?? ''] ?? 3;
            $ib = self::IMPORTANCE_ORDER[$b['importance'] ?? ''] ?? 3;
            if ($ia !== $ib) {
                return $ia <=> $ib;
            }

            return array_search($a['status_kind'], self::STATUS_ORDER, true)
                <=> array_search($b['status_kind'], self::STATUS_ORDER, true);
        });

        return $rows;
    }

    /**
     * Who played, who started, and their names in a finished game, per team
     * id. Basketball lists every player (a "didNotPlay" line has no stats);
     * football lists only the players with a stat line; soccer has no player
     * box score, so the "rosters" (the lineups and substitutes) are read.
     *
     * @return array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}
     */
    public static function box(mixed $summary): array
    {
        $summary = Json::obj($summary);
        $played = [];
        $starters = [];
        $athletes = [];
        foreach (Json::list(Json::obj($summary['boxscore'] ?? null)['players'] ?? null) as $block) {
            $block = Json::obj($block);
            $team = (string) Json::text(Json::obj($block['team'] ?? null)['id'] ?? null);
            $played[$team] ??= [];
            foreach (Json::list($block['statistics'] ?? null) as $category) {
                foreach (Json::list(Json::obj($category)['athletes'] ?? null) as $row) {
                    $row = Json::obj($row);
                    if (($row['didNotPlay'] ?? null) === true) {
                        continue;
                    }
                    if (array_key_exists('stats', $row) && empty($row['stats'])) {
                        continue;
                    }
                    $athlete = Json::obj($row['athlete'] ?? null);
                    $id = Json::text($athlete['id'] ?? null);
                    if ($id === null) {
                        continue;
                    }
                    $played[$team][] = $id;
                    if (($row['starter'] ?? null) === true) {
                        $starters[$team][] = $id;
                    }
                }
            }
        }
        foreach (Json::list($summary['rosters'] ?? null) as $block) {
            $block = Json::obj($block);
            $team = (string) Json::text(Json::obj($block['team'] ?? null)['id'] ?? null);
            foreach (Json::list($block['roster'] ?? null) as $row) {
                $row = Json::obj($row);
                $athlete = Json::obj($row['athlete'] ?? null);
                $id = Json::text($athlete['id'] ?? null);
                if ($id === null) {
                    continue;
                }
                $position = Json::obj($row['position'] ?? $athlete['position'] ?? null);
                $athletes[$id] = [
                    Json::text($athlete['displayName'] ?? null) ?? $id,
                    Json::text($position['abbreviation'] ?? null) ?? '',
                    Json::text($position['displayName'] ?? null) ?? '',
                ];
                $starter = ($row['starter'] ?? null) === true;
                $subbed = ($row['subbedIn'] ?? null) === true
                    || (Json::obj($row['subbedIn'] ?? null)['didSub'] ?? null) === true;
                if ($starter) {
                    $starters[$team][] = $id;
                }
                if ($starter || $subbed) {
                    $played[$team][] = $id;
                }
            }
        }
        $unique = fn (array $map) => array_map(fn (array $ids) => array_values(array_unique($ids)), $map);

        return ['played' => $unique($played), 'starters' => $unique($starters), 'athletes' => $athletes];
    }

    /**
     * The starting lineup ESPN shows for an upcoming game, per team id. A team
     * with fewer than 11 starters listed has no lineup yet.
     *
     * @return array<string, list<string>>
     */
    public static function lineups(mixed $summary): array
    {
        $out = [];
        foreach (self::box($summary)['starters'] as $team => $ids) {
            if (count($ids) >= 11) {
                $out[(string) $team] = $ids;
            }
        }

        return $out;
    }

    /**
     * The regular starters of a soccer team: players who started at least
     * REGULAR_STARTS of its last REGULAR_WINDOW games with a box score.
     *
     * @param  list<array{event_id: string}>  $games  newest first
     * @param  array<string, array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}>  $boxes
     * @return list<array{athlete_id: string, name: string, position: string, position_name: string, starts: int, games: int}>
     */
    public static function regulars(string $teamId, array $games, array $boxes): array
    {
        $read = array_slice(array_values(array_filter($games, fn (array $g) => isset($boxes[$g['event_id']]))), 0, self::REGULAR_WINDOW);
        $starts = [];
        // The name and position of a game the player started win: a game he
        // began on the bench lists his position as "SUB".
        $started = [];
        $seen = [];
        foreach ($read as $game) {
            $box = $boxes[$game['event_id']];
            foreach ($box['starters'][$teamId] ?? [] as $id) {
                $starts[$id] = ($starts[$id] ?? 0) + 1;
                $started[$id] ??= $box['athletes'][$id] ?? null;
            }
            $seen += $box['athletes'];
        }
        $names = array_filter($started) + $seen;
        $out = [];
        foreach ($starts as $id => $count) {
            $id = (string) $id;
            if ($count < self::REGULAR_STARTS) {
                continue;
            }
            [$name, $position, $positionName] = $names[$id] ?? [$id, '', ''];
            $out[] = [
                'athlete_id' => $id,
                'name' => $name,
                'position' => $position,
                'position_name' => $positionName,
                'starts' => $count,
                'games' => count($read),
            ];
        }
        usort($out, fn (array $a, array $b) => [$b['starts'], $a['name']] <=> [$a['starts'], $b['name']]);

        return $out;
    }

    /**
     * Regular starters missing from the lineup ESPN shows, as injury rows.
     *
     * @param  list<array{athlete_id: string, name: string, position: string, position_name: string, starts: int, games: int}>  $regulars
     * @param  list<string>  $lineup
     * @return list<array<string, mixed>>
     */
    public static function soccerAbsences(array $regulars, array $lineup): array
    {
        $rows = [];
        foreach ($regulars as $player) {
            if (in_array($player['athlete_id'], $lineup, true)) {
                continue;
            }
            $rows[] = self::row([
                'name' => $player['name'],
                'position' => $player['position'],
                'position_name' => $player['position_name'],
                'status' => 'Not in the starting lineup',
                'status_kind' => 'other',
                'importance' => $player['starts'] >= 4 ? 'high' : 'medium',
                'role' => 'starter',
                'athlete_id' => $player['athlete_id'],
                'starts' => $player['starts'],
            ]);
        }

        return self::sort($rows);
    }

    /**
     * The last game each injured player played, the team's games since, and
     * its record in them. Only games with a read box score count. A player
     * with no line in any of them is tracked=false (a football lineman never
     * has a stat line, and a long absence may have started before the season).
     *
     * @param  list<array<string, mixed>>  $injuries
     * @param  list<array{day: string, own: int, opp: int, event_id: string}>  $games  newest first
     * @param  array<string, array{played: array<string, list<string>>}>  $boxes
     * @return list<array<string, mixed>>
     */
    public static function addAbsences(array $injuries, string $teamId, array $games, array $boxes, bool $soccer = false): array
    {
        $read = array_values(array_filter($games, fn (array $g) => isset($boxes[$g['event_id']])));
        $out = [];
        foreach ($injuries as $injury) {
            $missed = [];
            $last = null;
            foreach ($read as $game) {
                $played = $boxes[$game['event_id']]['played'][$teamId] ?? [];
                if ($injury['athlete_id'] !== '' && in_array($injury['athlete_id'], $played, true)) {
                    $last = $game;
                    break;
                }
                $missed[] = $game;
            }
            if ($last === null) {
                $out[] = array_merge($injury, ['tracked' => false]);

                continue;
            }
            $out[] = array_merge($injury, [
                'tracked' => true,
                'last_played' => $last['day'],
                'games_missed' => count($missed),
                'record_without' => $missed === [] ? null : Form::record($missed, $soccer),
            ]);
        }

        return $out;
    }
}
