<?php

namespace App\Analysis\Elo;

use App\Analysis\League;

/**
 * Elo ratings from a game history. One rating per team: every team starts at
 * 1500, each game moves points from the loser to the winner, and at each new
 * season every rating moves part of the way back to 1500.
 *
 * - football: the FiveThirtyEight NFL update (margin of victory, damped when
 *   the favourite wins big).
 * - daily: the NBA update (and a logarithmic goal-margin multiplier in the NHL).
 * - soccer: a draw is half a win; the goal margin scales the move like the
 *   World Football Elo ratings (1, 1.5, then (11 + N) / 8).
 *
 * Only the rank leaves the server, never the rating.
 */
final class Elo
{
    public const MEAN = 1500.0;

    /**
     * The rating, games this season and rank of each team.
     *
     * @param  list<list<array{home_id: string, away_id: string, home_score: int, away_score: int, neutral: bool, day: string}>>  $seasons  oldest season first
     * @return array<string, array{rating: float, games: int, rank: ?int, rated: ?int}>
     */
    public static function rate(League $league, array $seasons): array
    {
        $params = $league->elo();
        $carry = (float) $params['carry'];
        $ratings = [];
        $seasonGames = [];
        $allGames = [];
        foreach ($seasons as $index => $season) {
            if ($index > 0) {
                foreach ($ratings as $team => $rating) {
                    $ratings[$team] = self::MEAN + $carry * ($rating - self::MEAN);
                }
                $seasonGames = [];
            }
            usort($season, fn (array $a, array $b) => strcmp($a['day'], $b['day']));
            foreach ($season as $game) {
                $home = $ratings[$game['home_id']] ?? self::MEAN;
                $away = $ratings[$game['away_id']] ?? self::MEAN;
                $shift = self::shift($league, $home, $away, $game);
                $ratings[$game['home_id']] = $home + $shift;
                $ratings[$game['away_id']] = $away - $shift;
                foreach ([$game['home_id'], $game['away_id']] as $team) {
                    $seasonGames[$team] = ($seasonGames[$team] ?? 0) + 1;
                    $allGames[$team] = ($allGames[$team] ?? 0) + 1;
                }
            }
        }

        $pool = self::pool($league, $ratings, $seasonGames, $allGames);
        $values = array_map(fn (string $team) => $ratings[$team], $pool);
        $out = [];
        foreach ($ratings as $team => $rating) {
            $team = (string) $team;
            $ranked = in_array($team, $pool, true);
            $out[$team] = [
                'rating' => $rating,
                'games' => $seasonGames[$team] ?? 0,
                'rank' => $ranked ? 1 + count(array_filter($values, fn (float $v) => $v > $rating)) : null,
                'rated' => $ranked ? count($pool) : null,
            ];
        }

        return $out;
    }

    /**
     * The teams that get a rank. Football and soccer rank the teams that
     * played this season (every rated team before the first game). The
     * day-by-day leagues rank the teams with enough games in the history
     * (college basketball drops lower-division opponents of one game).
     *
     * @param  array<array-key, float>  $ratings
     * @param  array<array-key, int>  $seasonGames
     * @param  array<array-key, int>  $allGames
     * @return list<string>
     */
    private static function pool(League $league, array $ratings, array $seasonGames, array $allGames): array
    {
        $teams = array_map('strval', array_keys($ratings));
        if ($league->isDaily()) {
            $min = (int) ($league->elo()['min_games'] ?? 0);

            return array_values(array_filter($teams, fn (string $t) => ($allGames[$t] ?? 0) >= $min));
        }
        $played = array_values(array_filter($teams, fn (string $t) => ($seasonGames[$t] ?? 0) > 0));

        return $played !== [] ? $played : $teams;
    }

    public static function expected(float $home, float $away, float $homeAdvantage): float
    {
        return 1.0 / (1.0 + 10 ** (-($home + $homeAdvantage - $away) / 400.0));
    }

    /**
     * The points the home side gains (the away side loses the same).
     *
     * @param  array{home_score: int, away_score: int, neutral: bool}  $game
     */
    public static function shift(League $league, float $home, float $away, array $game): float
    {
        $params = $league->elo();
        $k = (float) $params['k'];
        $hfa = $game['neutral'] ? 0.0 : (float) $params['home'];
        $expected = self::expected($home, $away, $hfa);
        $margin = $game['home_score'] - $game['away_score'];
        $actual = $margin > 0 ? 1.0 : ($margin < 0 ? 0.0 : 0.5);

        if ($league->isFootball()) {
            if ($margin === 0) {
                $multiplier = 1.0;
            } else {
                $winnerDiff = ($home + $hfa - $away) * ($margin > 0 ? 1 : -1);
                $multiplier = log(abs($margin) + 1) * 2.2 / ($winnerDiff * 0.001 + 2.2);
            }

            return $k * $multiplier * ($actual - $expected);
        }

        if ($league->isSoccer()) {
            $goals = abs($margin);
            $multiplier = match (true) {
                $goals <= 1 => 1.0,
                $goals === 2 => 1.5,
                default => (11 + $goals) / 8,
            };

            return $k * $multiplier * ($actual - $expected);
        }

        // Day-by-day leagues: a tie counts as a loss for the home side, as in
        // the original NBA model (ties do not happen there).
        $dElo = $home + $hfa - $away;
        if ((bool) ($params['hockey'] ?? false)) {
            $multiplier = 0.6686 * log(max(1, abs($margin))) + 0.8048;
        } else {
            $sign = $margin > 0 ? 1 : -1;
            $multiplier = ((abs($margin) + 3) ** 0.8) / (7.5 + 0.006 * $dElo * $sign);
        }

        return $k * $multiplier * (($margin > 0 ? 1.0 : 0.0) - $expected);
    }
}
