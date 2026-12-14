<?php

namespace App\Analysis;

use App\Analysis\Support\Day;
use App\Analysis\Support\Json;

/**
 * Reads an ESPN scoreboard payload: the games of one day (for the list) and
 * the finished games with their scores (for the history).
 */
final class Scoreboard
{
    /** All-star games are not real results. */
    private const ALL_STAR_CODES = ['AFC', 'NFC'];

    /** The 30 NBA teams; an NBA game of another team is an all-star game. */
    public const NBA_TEAMS = [
        'BOS', 'BKN', 'NY', 'PHI', 'TOR', 'CHI', 'CLE', 'DET', 'IND', 'MIL', 'ATL', 'CHA', 'MIA',
        'ORL', 'WSH', 'DEN', 'MIN', 'OKC', 'POR', 'UTAH', 'GS', 'LAC', 'LAL', 'PHX', 'SAC', 'DAL',
        'HOU', 'MEM', 'NO', 'SA',
    ];

    /**
     * The games of a scoreboard and its season, week and day.
     *
     * @return array{games: list<array<string, mixed>>, meta: array{season_year: ?int, season_type: ?int, week: ?int, date: ?string}}
     */
    public static function games(mixed $payload): array
    {
        $payload = Json::obj($payload);
        $season = Json::obj($payload['season'] ?? null);
        if ($season === []) {
            // A scoreboard asked for one day carries the season only in its league.
            $league = Json::obj(Json::list($payload['leagues'] ?? null)[0] ?? null);
            $leagueSeason = Json::obj($league['season'] ?? null);
            $season = [
                'year' => $leagueSeason['year'] ?? null,
                'type' => Json::obj($leagueSeason['type'] ?? null)['type'] ?? null,
            ];
        }
        $meta = [
            'season_year' => Json::int($season['year'] ?? null),
            'season_type' => Json::int($season['type'] ?? null),
            'week' => Json::int(Json::obj($payload['week'] ?? null)['number'] ?? null),
            'date' => Json::text(Json::obj($payload['day'] ?? null)['date'] ?? null),
        ];
        $games = [];
        foreach (Json::list($payload['events'] ?? null) as $event) {
            $event = Json::obj($event);
            $comp = Json::obj(Json::list($event['competitions'] ?? null)[0] ?? null);
            if ($comp === []) {
                continue;
            }
            $sides = [];
            foreach (Json::list($comp['competitors'] ?? null) as $row) {
                $row = Json::obj($row);
                $where = $row['homeAway'] ?? null;
                if (($where === 'home' || $where === 'away') && ($side = self::side($row)) !== null) {
                    $sides[$where] = $side;
                }
            }
            if (! isset($sides['home'], $sides['away'])) {
                continue;
            }
            $venue = Json::obj($comp['venue'] ?? null);
            $status = Json::obj(Json::obj($comp['status'] ?? null)['type'] ?? null);
            $games[] = [
                'espn_id' => (string) Json::text($event['id'] ?? null),
                'start_time' => Json::text($event['date'] ?? null),
                'venue' => Json::text($venue['fullName'] ?? null),
                'broadcast' => self::broadcast($comp),
                'state' => Json::text($status['state'] ?? null) ?? 'pre',
                'neutral' => ($comp['neutralSite'] ?? null) === true,
                'indoor' => ($venue['indoor'] ?? null) === true,
                'home' => $sides['home'],
                'away' => $sides['away'],
            ];
        }

        return ['games' => $games, 'meta' => $meta];
    }

    /**
     * @param  array<array-key, mixed>  $competitor
     * @return array{id: string, abbr: string, name: string, location: string, record: string, home_record: string, road_record: string}|null
     */
    private static function side(array $competitor): ?array
    {
        $team = Json::obj($competitor['team'] ?? null);
        $id = Json::text($team['id'] ?? null);
        if ($id === null) {
            return null;
        }
        $records = [];
        foreach (Json::list($competitor['records'] ?? $competitor['record'] ?? null) as $row) {
            $row = Json::obj($row);
            $kind = strtolower((string) Json::text($row['type'] ?? null));
            $summary = Json::text($row['summary'] ?? null) ?? Json::text($row['displayValue'] ?? null);
            if ($kind !== '' && $summary !== null) {
                $records[$kind] = $summary;
            }
        }
        $abbr = Json::text($team['abbreviation'] ?? null) ?? $id;

        return [
            'id' => $id,
            'abbr' => $abbr,
            'name' => Json::text($team['displayName'] ?? null) ?? Json::text($team['name'] ?? null) ?? $abbr,
            'location' => Json::text($team['location'] ?? null) ?? '',
            'record' => $records['total'] ?? '',
            'home_record' => $records['home'] ?? '',
            'road_record' => $records['road'] ?? $records['away'] ?? '',
        ];
    }

    /**
     * @param  array<array-key, mixed>  $comp
     */
    private static function broadcast(array $comp): ?string
    {
        foreach (Json::list($comp['broadcasts'] ?? null) as $row) {
            $names = Json::list(Json::obj($row)['names'] ?? null);
            if (isset($names[0]) && is_string($names[0])) {
                return $names[0];
            }
        }

        return Json::text($comp['broadcast'] ?? null);
    }

    /**
     * The finished games of a scoreboard, for the history.
     *
     * @return list<array{espn_id: string, day: string, home_id: string, away_id: string, home_abbr: string, away_abbr: string, home_score: int, away_score: int, neutral: bool, home_periods: list<int>, away_periods: list<int>}>
     */
    public static function results(mixed $payload, League $league): array
    {
        $out = [];
        foreach (Json::list(Json::obj($payload)['events'] ?? null) as $event) {
            $event = Json::obj($event);
            $comp = Json::obj(Json::list($event['competitions'] ?? null)[0] ?? null);
            $status = Json::obj(Json::obj($comp['status'] ?? null)['type'] ?? null);
            if (($status['completed'] ?? null) !== true) {
                continue;
            }
            $sides = [];
            foreach (Json::list($comp['competitors'] ?? null) as $row) {
                $row = Json::obj($row);
                $team = Json::obj($row['team'] ?? null);
                $id = Json::text($team['id'] ?? null);
                $abbr = Json::text($team['abbreviation'] ?? null) ?? '';
                $score = Json::int(is_array($row['score'] ?? null) ? $row['score']['value'] ?? null : $row['score'] ?? null);
                $where = $row['homeAway'] ?? null;
                if ($id === null || $score === null || ! in_array($where, ['home', 'away'], true)) {
                    continue;
                }
                $sides[$where] = [
                    'id' => $id,
                    'abbr' => $abbr,
                    'score' => $score,
                    'periods' => self::periods($row['linescores'] ?? null),
                ];
            }
            if (! isset($sides['home'], $sides['away']) || self::allStar($league, $sides)) {
                continue;
            }
            $day = Day::parse(Json::text($event['date'] ?? null) ?? Json::text($comp['date'] ?? null));
            if ($day === null) {
                continue;
            }
            $homePeriods = $sides['home']['periods'];
            $awayPeriods = $sides['away']['periods'];
            if ($league->isSoccer()) {
                [$homePeriods, $awayPeriods] = self::soccerHalves(
                    $comp, $sides['home']['id'], $sides['away']['id'],
                    $sides['home']['score'], $sides['away']['score'],
                );
            }
            $out[] = [
                'espn_id' => (string) Json::text($event['id'] ?? null),
                'day' => $day->format('Y-m-d'),
                'home_id' => $sides['home']['id'],
                'away_id' => $sides['away']['id'],
                'home_abbr' => $sides['home']['abbr'],
                'away_abbr' => $sides['away']['abbr'],
                'home_score' => $sides['home']['score'],
                'away_score' => $sides['away']['score'],
                'neutral' => ($comp['neutralSite'] ?? null) === true,
                'home_periods' => $homePeriods,
                'away_periods' => $awayPeriods,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array{id: string, abbr: string, score: int, periods: list<int>}>  $sides
     */
    private static function allStar(League $league, array $sides): bool
    {
        foreach ($sides as $side) {
            if ($league->isFootball() && in_array($side['abbr'], self::ALL_STAR_CODES, true)) {
                return true;
            }
            if ($league->sport === 'basketball/nba' && ! in_array($side['abbr'], self::NBA_TEAMS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Points per period from an ESPN "linescores" list. Empty when any period
     * has no number, so a partial line never reads as a real one.
     *
     * @return list<int>
     */
    public static function periods(mixed $linescores): array
    {
        if (! is_array($linescores) || ! array_is_list($linescores)) {
            return [];
        }
        $out = [];
        foreach ($linescores as $row) {
            $value = Json::float(Json::obj($row)['value'] ?? null);
            if ($value === null) {
                return [];
            }
            $out[] = (int) $value;
        }

        return $out;
    }

    /**
     * Goals per half in a soccer game, from the goal list ("details"). A goal
     * in first-half stoppage time ("45'+2'") counts in the first half; extra
     * time and shoot-outs are left out. Empty when the goal list does not
     * add up to the final score.
     *
     * @param  array<array-key, mixed>  $comp
     * @return array{0: list<int>, 1: list<int>}
     */
    public static function soccerHalves(array $comp, string $homeId, string $awayId, int $homeScore, int $awayScore): array
    {
        $home = [0, 0];
        $away = [0, 0];
        $extra = 0;
        foreach (Json::list($comp['details'] ?? null) as $detail) {
            $detail = Json::obj($detail);
            if (($detail['scoringPlay'] ?? null) !== true || ($detail['shootout'] ?? null) === true) {
                continue;
            }
            $clock = Json::obj($detail['clock'] ?? null);
            $seconds = Json::float($clock['value'] ?? null) ?? 0.0;
            $shown = (string) Json::text($clock['displayValue'] ?? null);
            if (str_starts_with($shown, "45'+") || $seconds <= 45 * 60) {
                $half = 0;
            } elseif (str_starts_with($shown, "90'+") || $seconds <= 90 * 60) {
                $half = 1;
            } else {
                $extra++;

                continue;
            }
            $team = Json::text(Json::obj($detail['team'] ?? null)['id'] ?? null);
            if ($team === $homeId) {
                $home[$half]++;
            } elseif ($team === $awayId) {
                $away[$half]++;
            }
        }
        if ($extra === 0 && array_sum($home) === $homeScore && array_sum($away) === $awayScore) {
            return [$home, $away];
        }

        return [[], []];
    }
}
