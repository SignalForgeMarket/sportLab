<?php

namespace App\Analysis;

use App\Models\Game;
use Carbon\CarbonImmutable;

/**
 * A team's form from the stored history: results, streak, points per period
 * and earlier meetings.
 */
final class Form
{
    /**
     * One team's finished games, newest first, played before $before.
     *
     * @param  iterable<Game>  $games
     * @return list<array{day: string, home: bool, own: int, opp: int, own_periods: list<int>, opp_periods: list<int>, event_id: string}>
     */
    public static function teamGames(iterable $games, string $team, ?CarbonImmutable $before): array
    {
        $rows = [];
        $limit = $before?->format('Y-m-d');
        foreach ($games as $g) {
            $day = $g->day->format('Y-m-d');
            if ($limit !== null && $day >= $limit) {
                continue;
            }
            if ($g->home_id === $team) {
                $rows[] = [
                    'day' => $day, 'home' => true, 'own' => $g->home_score, 'opp' => $g->away_score,
                    'own_periods' => $g->home_periods ?? [], 'opp_periods' => $g->away_periods ?? [],
                    'event_id' => $g->espn_id,
                ];
            } elseif ($g->away_id === $team) {
                $rows[] = [
                    'day' => $day, 'home' => false, 'own' => $g->away_score, 'opp' => $g->home_score,
                    'own_periods' => $g->away_periods ?? [], 'opp_periods' => $g->home_periods ?? [],
                    'event_id' => $g->espn_id,
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp($b['day'], $a['day']));

        return $rows;
    }

    /**
     * "W", "L", or the tie letter ("T", or "D" in soccer).
     *
     * @param  array{own: int, opp: int}  $game
     */
    public static function result(array $game, string $tie = 'T'): string
    {
        return $game['own'] > $game['opp'] ? 'W' : ($game['own'] < $game['opp'] ? 'L' : $tie);
    }

    /**
     * The current run of equal results, e.g. "W3"; null with no games.
     *
     * @param  list<array{own: int, opp: int}>  $games  newest first
     */
    public static function streak(array $games, string $tie = 'T'): ?string
    {
        if ($games === []) {
            return null;
        }
        $first = self::result($games[0], $tie);
        $count = 0;
        foreach ($games as $game) {
            if (self::result($game, $tie) !== $first) {
                break;
            }
            $count++;
        }

        return $first.$count;
    }

    /**
     * A record like "7-3" (soccer: wins-draws-losses, "7-2-1"; others add
     * ties only when there are some).
     *
     * @param  list<array{own: int, opp: int}>  $games
     */
    public static function record(array $games, bool $soccer = false): string
    {
        if ($games === []) {
            return '';
        }
        $wins = count(array_filter($games, fn (array $g) => $g['own'] > $g['opp']));
        $losses = count(array_filter($games, fn (array $g) => $g['own'] < $g['opp']));
        $ties = count($games) - $wins - $losses;
        if ($soccer) {
            return "{$wins}-{$ties}-{$losses}";
        }

        return "{$wins}-{$losses}".($ties > 0 ? "-{$ties}" : '');
    }

    /**
     * @param  list<float|int>  $values
     */
    public static function avg(array $values): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /**
     * Average points per period, half and game. Only games with every
     * regulation period listed count; the game totals include overtime. With
     * four quarters each half is two quarters; with two halves (college
     * basketball, soccer) the periods are the halves; three hockey periods
     * have no halves.
     *
     * @param  list<array{own: int, opp: int, own_periods: list<int>, opp_periods: list<int>}>  $games
     * @return array{games: int, quarters_for: list<float>, quarters_against: list<float>, first_half_for: ?float, first_half_against: ?float, second_half_for: ?float, second_half_against: ?float, game_for: ?float, game_against: ?float}
     */
    public static function periodLine(array $games, int $periods): array
    {
        $full = array_values(array_filter(
            $games,
            fn (array $g) => count($g['own_periods']) >= $periods && count($g['opp_periods']) >= $periods,
        ));
        if ($full === []) {
            return [
                'games' => 0, 'quarters_for' => [], 'quarters_against' => [],
                'first_half_for' => null, 'first_half_against' => null,
                'second_half_for' => null, 'second_half_against' => null,
                'game_for' => null, 'game_against' => null,
            ];
        }
        $mean = fn (array $values) => round(array_sum($values) / count($values), 1);
        $half = function (bool $own, bool $first) use ($full, $periods, $mean): ?float {
            if ($periods % 2 === 1) {
                return null;
            }
            $size = intdiv($periods, 2);
            $offset = $first ? 0 : $size;

            return $mean(array_map(
                fn (array $g) => array_sum(array_slice($own ? $g['own_periods'] : $g['opp_periods'], $offset, $size)),
                $full,
            ));
        };
        $for = [];
        $against = [];
        for ($i = 0; $i < $periods; $i++) {
            $for[] = $mean(array_map(fn (array $g) => $g['own_periods'][$i], $full));
            $against[] = $mean(array_map(fn (array $g) => $g['opp_periods'][$i], $full));
        }

        return [
            'games' => count($full),
            'quarters_for' => $for,
            'quarters_against' => $against,
            'first_half_for' => $half(true, true),
            'first_half_against' => $half(false, true),
            'second_half_for' => $half(true, false),
            'second_half_against' => $half(false, false),
            'game_for' => $mean(array_map(fn (array $g) => $g['own'], $full)),
            'game_against' => $mean(array_map(fn (array $g) => $g['opp'], $full)),
        ];
    }

    /**
     * The period lines of the season, the last ten and last five games, and
     * today's condition (home or road).
     *
     * @param  list<array{home: bool, own: int, opp: int, own_periods: list<int>, opp_periods: list<int>}>  $games
     * @return array{season: array<string, mixed>, last_ten: array<string, mixed>, last_five: array<string, mixed>, condition: array<string, mixed>}
     */
    public static function scoring(array $games, bool $home, int $periods): array
    {
        return [
            'season' => self::periodLine($games, $periods),
            'last_ten' => self::periodLine(array_slice($games, 0, 10), $periods),
            'last_five' => self::periodLine(array_slice($games, 0, 5), $periods),
            'condition' => self::periodLine(array_values(array_filter($games, fn (array $g) => $g['home'] === $home)), $periods),
        ];
    }

    /**
     * Each team's place in the league in attack (most points or goals for
     * per game is #1) and in defense (fewest against per game is #1). Only
     * the teams of $pool are ranked, and only those with at least half the
     * median number of games, so an opponent from a lower division with one
     * game does not top the table. Equal averages share a place.
     *
     * @param  iterable<array{home_id: string, away_id: string, home_score: int, away_score: int}>  $games
     * @param  list<string>  $pool
     * @return array{teams: int, ranks: array<string, array{offense: int, defense: int}>}
     */
    public static function unitRanks(iterable $games, array $pool): array
    {
        $in = array_fill_keys($pool, true);
        $sum = [];
        foreach ($games as $g) {
            foreach ([[$g['home_id'], $g['home_score'], $g['away_score']], [$g['away_id'], $g['away_score'], $g['home_score']]] as [$team, $own, $opp]) {
                $team = (string) $team;
                if (! isset($in[$team])) {
                    continue;
                }
                $sum[$team] ??= ['games' => 0, 'for' => 0, 'against' => 0];
                $sum[$team]['games']++;
                $sum[$team]['for'] += $own;
                $sum[$team]['against'] += $opp;
            }
        }
        if ($sum === []) {
            return ['teams' => 0, 'ranks' => []];
        }
        $counts = array_column($sum, 'games');
        sort($counts);
        $median = $counts[intdiv(count($counts), 2)];
        $min = (int) ceil($median / 2);
        $for = [];
        $against = [];
        foreach ($sum as $team => $s) {
            if ($s['games'] < $min) {
                continue;
            }
            $for[$team] = $s['for'] / $s['games'];
            $against[$team] = $s['against'] / $s['games'];
        }
        $place = function (array $values, bool $highFirst): array {
            $ranks = [];
            foreach ($values as $team => $value) {
                $better = 0;
                foreach ($values as $other) {
                    if ($highFirst ? $other > $value + 1e-9 : $other < $value - 1e-9) {
                        $better++;
                    }
                }
                $ranks[(string) $team] = $better + 1;
            }

            return $ranks;
        };
        $offense = $place($for, true);
        $defense = $place($against, false);
        $ranks = [];
        foreach ($offense as $team => $rank) {
            $ranks[$team] = ['offense' => $rank, 'defense' => $defense[$team]];
        }

        return ['teams' => count($ranks), 'ranks' => $ranks];
    }

    /**
     * One team's last games against anyone, newest first, played before
     * $before: the date, home or away, the opponent, the score and the result.
     *
     * @param  iterable<Game>  $games
     * @return list<array{date: string, home: bool, opponent_abbr: string, own: int, opp: int, result: string}>
     */
    public static function recentGames(iterable $games, string $team, ?CarbonImmutable $before, string $tie = 'T', int $count = 5): array
    {
        $limit = $before?->format('Y-m-d');
        $found = [];
        foreach ($games as $g) {
            $day = $g->day->format('Y-m-d');
            if (($g->home_id !== $team && $g->away_id !== $team) || ($limit !== null && $day >= $limit)) {
                continue;
            }
            $home = $g->home_id === $team;
            $row = [
                'date' => $day,
                'home' => $home,
                'opponent_abbr' => $home ? $g->away_abbr : $g->home_abbr,
                'own' => $home ? $g->home_score : $g->away_score,
                'opp' => $home ? $g->away_score : $g->home_score,
            ];
            $row['result'] = self::result($row, $tie);
            $found[] = $row;
        }
        usort($found, fn (array $a, array $b) => strcmp($b['date'], $a['date']));

        return array_slice($found, 0, $count);
    }

    /**
     * Earlier meetings of the two teams, newest first.
     *
     * @param  iterable<Game>  $games
     * @param  array{id: string, abbr: string}  $away
     * @param  array{id: string, abbr: string}  $home
     * @return array{away_wins: int, home_wins: int, ties: int, seasons: int, meetings: list<array{date: string, home_abbr: string, away_abbr: string, home_score: int, away_score: int, winner_abbr: ?string}>}
     */
    public static function headToHead(iterable $games, array $away, array $home, ?CarbonImmutable $before, int $seasons): array
    {
        $abbr = [$away['id'] => $away['abbr'], $home['id'] => $home['abbr']];
        $pair = [$away['id'], $home['id']];
        sort($pair);
        $limit = $before?->format('Y-m-d');
        $found = [];
        foreach ($games as $g) {
            $teams = [$g->home_id, $g->away_id];
            sort($teams);
            $day = $g->day->format('Y-m-d');
            if ($teams !== $pair || ($limit !== null && $day >= $limit)) {
                continue;
            }
            $found[] = $g;
        }
        usort($found, fn (Game $a, Game $b) => strcmp($b->day->format('Y-m-d'), $a->day->format('Y-m-d')));
        $out = ['away_wins' => 0, 'home_wins' => 0, 'ties' => 0, 'seasons' => $seasons, 'meetings' => []];
        foreach ($found as $g) {
            $winner = null;
            if ($g->home_score === $g->away_score) {
                $out['ties']++;
            } else {
                $winner = $g->home_score > $g->away_score ? $g->home_id : $g->away_id;
                $winner === $away['id'] ? $out['away_wins']++ : $out['home_wins']++;
            }
            $out['meetings'][] = [
                'date' => $g->day->format('Y-m-d'),
                'home_abbr' => $abbr[$g->home_id],
                'away_abbr' => $abbr[$g->away_id],
                'home_score' => $g->home_score,
                'away_score' => $g->away_score,
                'winner_abbr' => $winner === null ? null : $abbr[$winner],
            ];
        }

        return $out;
    }
}
