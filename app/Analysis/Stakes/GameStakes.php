<?php

namespace App\Analysis\Stakes;

/**
 * Game stakes: how much one game matters to each team. Late in a season a
 * team that is out of the race, or already in, often plays with less effort
 * or rests its starters. Each team gets a level (high / medium / low / none)
 * and the reason, read from the ESPN standings (ESPN sends no clinched or
 * eliminated flag, so both are computed here).
 *
 * - NFL, NBA, NHL (seeds): a number of postseason places per conference. A
 *   team is eliminated or clinched by exact win counts; otherwise the rest of
 *   the season is simulated and the leverage (the chance to reach the line if
 *   the team wins today minus the chance if it loses) sets the level.
 * - College football (bowl): the exact binomial chance of 6 wins; a top-two
 *   conference team from mid-season plays for the conference title.
 * - Men's college basketball (conference): the race for a top-four
 *   conference seed on the conference record.
 * - Soccer (table): the zones ESPN marks on the table (title, continental
 *   places, playoffs, relegation). The rest of the season is simulated with
 *   draws; the zone this game moves the most is the one reported.
 *
 * Every postseason game is high; preseason games get no stakes.
 */
final class GameStakes
{
    public const SIMULATIONS = 2000;

    public const SEED = 7;

    private const EARLY_SEASON_SHARE = 0.4;

    private const FAR_CHANCE = 0.15;

    private const OUT_CHANCE = 0.02;

    private const POSTSEASON_TYPE = 3;

    private const PRESEASON_TYPE = 1;

    /** The chance of a draw in one soccer game. */
    private const DRAW_RATE = 0.26;

    /** At or above this share of the season, a soccer team with nothing to win reads "nothing to play for". */
    private const LATE_SEASON_SHARE = 0.6;

    /**
     * The stakes of every team in $playing (team id => today's opponent id).
     *
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    public static function forTeams(string $ruleName, mixed $payload, array $playing, ?int $seasonType, ?int $seasonGames = null): array
    {
        $rule = Rule::for($ruleName);
        if ($rule === null) {
            return [];
        }
        if ($rule->kind === 'table') {
            return self::tableStakes(Standings::parse($payload, true), $rule, $playing, $seasonGames);
        }
        if ($seasonType === self::PRESEASON_TYPE) {
            return [];
        }
        $table = Standings::parse($payload);
        if ($seasonType !== null && $seasonType >= self::POSTSEASON_TYPE) {
            $out = [];
            foreach (array_keys($playing) as $team) {
                $out[$team] = isset($table[$team])
                    ? self::fixed($table[$team], $rule, 'high', 'postseason')
                    : self::out($rule, 'high', 'postseason');
            }

            return $out;
        }

        return match ($rule->kind) {
            'bowl' => self::bowlStakes($table, $rule, $playing),
            'conference' => self::conferenceStakes($table, $rule, $playing),
            default => self::seedsStakes($table, $rule, $playing),
        };
    }

    public static function gamesLeft(Standing $row, Rule $rule): int
    {
        return max(0, $rule->seasonGames - $row->played());
    }

    /**
     * @return array{0: float, 1: float}
     */
    private static function strength(Standing $row): array
    {
        return $row->strength ?? [$row->score(), $row->played() - $row->score()];
    }

    public static function winRate(Standing $row, Rule $rule): float
    {
        [$wins, $other] = self::strength($row);

        return ($wins + 0.5 * $rule->priorGames) / ($wins + $other + $rule->priorGames);
    }

    /**
     * @param  list<Standing>  $group
     * @return list<Standing>
     */
    private static function rivals(Standing $row, array $group): array
    {
        return array_values(array_filter($group, fn (Standing $o) => $o->teamId !== $row->teamId));
    }

    /**
     * @param  list<Standing>  $group
     * @return list<Standing>
     */
    private static function divisionRivals(Standing $row, array $group): array
    {
        return array_values(array_filter(
            self::rivals($row, $group),
            fn (Standing $o) => $row->division !== null && $o->division === $row->division,
        ));
    }

    /**
     * The places left after the division places.
     *
     * @param  list<Standing>  $group
     */
    public static function wildcards(array $group, Rule $rule): int
    {
        if (! $rule->divisions) {
            return $rule->line;
        }
        $divisions = array_unique(array_filter(array_map(fn (Standing $r) => $r->division, $group)));

        return $rule->line - $rule->divisionPlaces * count($divisions);
    }

    /**
     * Sure out: no division place left (when divisions count) and at least
     * "line" teams already have more wins than this team can reach.
     *
     * @param  list<Standing>  $group
     */
    public static function eliminated(Standing $row, array $group, Rule $rule): bool
    {
        $best = $row->score() + self::gamesLeft($row, $rule);
        if ($rule->divisions && $row->division !== null) {
            $above = count(array_filter(self::divisionRivals($row, $group), fn (Standing $o) => $o->score() > $best));
            if ($above < $rule->divisionPlaces) {
                return false;
            }
            if (self::wildcards($group, $rule) <= 0) {
                return true;
            }
        }

        return count(array_filter(self::rivals($row, $group), fn (Standing $o) => $o->score() > $best)) >= $rule->line;
    }

    /**
     * Sure in: fewer division rivals can reach it than there are division
     * places, or fewer teams can reach it than there are wild cards.
     *
     * @param  list<Standing>  $group
     */
    public static function clinched(Standing $row, array $group, Rule $rule): bool
    {
        $canReach = fn (Standing $o) => $o->score() + self::gamesLeft($o, $rule) >= $row->score();
        if ($rule->divisions && $row->division !== null
            && count(array_filter(self::divisionRivals($row, $group), $canReach)) < $rule->divisionPlaces) {
            return true;
        }

        return count(array_filter(self::rivals($row, $group), $canReach)) < self::wildcards($group, $rule);
    }

    /**
     * The best "places" teams of each division, then the best of the rest up
     * to "line". The finals carry a small random tiebreak.
     *
     * @param  array<string, float>  $finals
     * @param  array<string, ?string>  $divisionOf
     * @return array<string, true>
     */
    public static function divisionQualifiers(array $finals, array $divisionOf, int $line, int $places = 1): array
    {
        $byDivision = [];
        foreach ($finals as $team => $value) {
            $division = $divisionOf[$team] ?? null;
            if ($division !== null && $division !== '') {
                $byDivision[$division][$team] = $value;
            }
        }
        $winners = [];
        foreach ($byDivision as $teams) {
            arsort($teams);
            foreach (array_slice(array_keys($teams), 0, $places) as $team) {
                $winners[(string) $team] = true;
            }
        }
        $rest = array_diff_key($finals, $winners);
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, max(0, $line - count($winners))) as $team) {
            $winners[(string) $team] = true;
        }

        return $winners;
    }

    /**
     * The chance a team finishes inside the line; a tie on the line is split.
     *
     * @param  array<string, float>  $finals
     */
    public static function placeChance(string $team, array $finals, int $line): float
    {
        $mine = $finals[$team];
        $greater = 0;
        $equal = 0;
        foreach ($finals as $other => $value) {
            if ((string) $other === $team) {
                continue;
            }
            if ($value > $mine) {
                $greater++;
            } elseif ($value === $mine) {
                $equal++;
            }
        }
        $slots = $line - $greater;
        if ($slots <= 0) {
            return 0.0;
        }
        if ($slots > $equal) {
            return 1.0;
        }

        return $slots / ($equal + 1);
    }

    /**
     * (chance now, chance if win, chance if loss) for each team of $playing
     * in this group. An opponent in the same group takes the other result.
     *
     * @param  list<Standing>  $group
     * @param  array<string, ?string>  $playing
     * @return array<string, array{0: float, 1: float, 2: float}>
     */
    public static function simulateGroup(array $group, Rule $rule, array $playing, int $sims = self::SIMULATIONS, int $seed = self::SEED): array
    {
        $rng = new Rng($seed);
        $ids = [];
        $shape = [];
        $rest = [];
        $score = [];
        $divisionOf = [];
        foreach ($group as $r) {
            $ids[$r->teamId] = true;
            [$w, $o] = self::strength($r);
            $shape[$r->teamId] = [$w + 0.5 * $rule->priorGames, $o + 0.5 * $rule->priorGames];
            $rest[$r->teamId] = max(0, self::gamesLeft($r, $rule) - (array_key_exists($r->teamId, $playing) ? 1 : 0));
            $score[$r->teamId] = $r->score();
            $divisionOf[$r->teamId] = $r->division;
        }
        $targets = array_values(array_filter(array_map('strval', array_keys($playing)), fn (string $t) => isset($ids[$t])));
        // Hits per slot: 0 = now, 1 = if the team wins today, 2 = if it loses.
        $hits = [0 => array_fill_keys($targets, 0.0), 1 => array_fill_keys($targets, 0.0), 2 => array_fill_keys($targets, 0.0)];
        $chance = fn (string $team, array $finals) => $rule->divisions
            ? (isset(self::divisionQualifiers($finals, $divisionOf, $rule->line, $rule->divisionPlaces)[$team]) ? 1.0 : 0.0)
            : self::placeChance($team, $finals, $rule->line);

        for ($s = 0; $s < $sims; $s++) {
            $rate = [];
            foreach ($shape as $team => [$a, $b]) {
                $rate[$team] = $rng->beta($a, $b);
            }
            $base = [];
            foreach ($score as $team => $value) {
                $base[$team] = $value + $rng->binomial($rest[$team], $rate[$team])
                    + ($rule->divisions ? $rng->float() * 0.01 : 0.0);
            }
            $today = [];
            foreach ($targets as $t) {
                if (array_key_exists($t, $today)) {
                    continue;
                }
                $won = $rng->float() < $rate[$t] ? 1.0 : 0.0;
                $today[$t] = $won;
                $opponent = $playing[$t];
                if ($opponent !== null && isset($ids[$opponent])) {
                    $today[$opponent] = 1.0 - $won;
                }
            }
            $finals = [];
            foreach ($base as $team => $value) {
                $finals[(string) $team] = $value + ($today[$team] ?? 0.0);
            }
            foreach ($targets as $t) {
                $hits[0][$t] += $chance($t, $finals);
                $opponent = $playing[$t];
                foreach ([1 => 1.0, 2 => 0.0] as $slot => $won) {
                    $forced = $finals;
                    $forced[$t] = $base[$t] + $won;
                    if ($opponent !== null && isset($ids[$opponent])) {
                        $forced[$opponent] = $base[$opponent] + 1.0 - $won;
                    }
                    $hits[$slot][$t] += $chance($t, $forced);
                }
            }
        }
        $out = [];
        foreach ($targets as $t) {
            $out[$t] = [$hits[0][$t] / $sims, $hits[1][$t] / $sims, $hits[2][$t] / $sims];
        }

        return $out;
    }

    /** The chance of at least $need wins in $games games. */
    public static function atLeast(int $need, int $games, float $p): float
    {
        if ($need <= 0) {
            return 1.0;
        }
        $sum = 0.0;
        for ($k = $need; $k <= $games; $k++) {
            $sum += self::choose($games, $k) * $p ** $k * (1 - $p) ** ($games - $k);
        }

        return $sum;
    }

    private static function choose(int $n, int $k): float
    {
        $result = 1.0;
        for ($i = 1; $i <= $k; $i++) {
            $result *= ($n - $k + $i) / $i;
        }

        return $result;
    }

    public static function levelFor(float $leverage, Rule $rule): string
    {
        return $leverage >= $rule->high ? 'high' : ($leverage >= $rule->medium ? 'medium' : 'low');
    }

    private static function lowReason(Standing $row, Rule $rule, float $chance, int $seasonGames): string
    {
        if ($chance < self::FAR_CHANCE) {
            return 'long_shot';
        }
        if ($chance > 1 - self::FAR_CHANCE) {
            return 'safe';
        }

        return $row->played() < self::EARLY_SEASON_SHARE * $seasonGames ? 'early_season' : 'race';
    }

    /**
     * @return array<string, mixed>
     */
    private static function race(Standing $row, Rule $rule, float $now, float $win, float $loss): array
    {
        $level = self::levelFor($win - $loss, $rule);
        if ($win < self::OUT_CHANCE) {
            [$level, $reason] = ['none', 'out_of_race'];
        } else {
            $reason = $level !== 'low' ? 'race' : self::lowReason($row, $rule, $now, $rule->seasonGames);
        }

        return array_merge(self::fixed($row, $rule, $level, $reason), [
            'chance' => round($now, 3),
            'chance_if_win' => round($win, 3),
            'chance_if_loss' => round($loss, 3),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function fixed(Standing $row, Rule $rule, string $level, string $reason, ?int $line = null, ?int $gamesLeft = null): array
    {
        return [
            'level' => $level,
            'reason' => $reason,
            'kind' => $rule->kind,
            'line' => $line ?? $rule->line,
            'group' => $row->group !== '' ? $row->group : null,
            'seed' => $rule->kind === 'table' ? $row->rank : $row->seed,
            'games_left' => $gamesLeft ?? self::gamesLeft($row, $rule),
            'chance' => null,
            'chance_if_win' => null,
            'chance_if_loss' => null,
            'zone' => null,
            'zone_label' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function out(Rule $rule, string $level, string $reason): array
    {
        return [
            'level' => $level, 'reason' => $reason, 'kind' => $rule->kind, 'line' => $rule->line,
            'group' => null, 'seed' => null, 'games_left' => null, 'chance' => null,
            'chance_if_win' => null, 'chance_if_loss' => null, 'zone' => null, 'zone_label' => null,
        ];
    }

    /**
     * @param  array<string, Standing>  $table
     * @return array<string, list<Standing>>
     */
    private static function groups(array $table): array
    {
        $groups = [];
        foreach ($table as $row) {
            $groups[$row->group][] = $row;
        }

        return $groups;
    }

    /**
     * @param  array<string, Standing>  $table
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    public static function seedsStakes(array $table, Rule $rule, array $playing): array
    {
        $out = [];
        $groups = self::groups($table);
        $open = [];
        foreach ($playing as $team => $opponent) {
            $team = (string) $team;
            $row = $table[$team] ?? null;
            if ($row === null) {
                continue;
            }
            $group = $groups[$row->group];
            if (self::eliminated($row, $group, $rule)) {
                $out[$team] = self::fixed($row, $rule, 'none', 'eliminated');
            } elseif (self::clinched($row, $group, $rule)) {
                $out[$team] = self::fixed($row, $rule, 'low', 'clinched');
            } else {
                $open[$row->group][$team] = $opponent;
            }
        }
        foreach ($open as $name => $teams) {
            foreach (self::simulateGroup($groups[$name], $rule, $teams) as $team => [$now, $win, $loss]) {
                $out[$team] = self::race($table[$team], $rule, $now, $win, $loss);
            }
        }

        return $out;
    }

    /**
     * College basketball: the race for a top conference seed on the
     * conference record. A game against a team of another conference does not
     * count; a team out of the top seeds still plays the conference
     * tournament, so it gets "low", never "none".
     *
     * @param  array<string, Standing>  $table
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    public static function conferenceStakes(array $table, Rule $rule, array $playing): array
    {
        $conf = [];
        foreach ($table as $team => $row) {
            if ($row->conference !== null) {
                $conf[$team] = $row->with([
                    'wins' => $row->conference[0],
                    'losses' => $row->conference[1],
                    'ties' => 0,
                    'strength' => [$row->score(), $row->played() - $row->score()],
                ]);
            }
        }
        $out = [];
        $race = [];
        foreach ($playing as $team => $opponent) {
            $team = (string) $team;
            $row = $conf[$team] ?? null;
            if ($row === null) {
                continue;
            }
            $rival = $conf[$opponent ?? ''] ?? null;
            if ($rival === null || $rival->group !== $row->group) {
                $out[$team] = self::fixed($row, $rule, 'low', 'non_conference');
            } else {
                $race[$team] = $opponent;
            }
        }
        foreach (self::seedsStakes($conf, $rule, $race) as $team => $stakes) {
            if ($stakes['level'] === 'none') {
                $stakes = array_merge($stakes, ['level' => 'low', 'reason' => 'no_top_seed']);
            } elseif ($stakes['reason'] === 'clinched') {
                $stakes['reason'] = 'top_seed';
            }
            $out[$team] = $stakes;
        }

        return $out;
    }

    /**
     * @param  array<string, Standing>  $table
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    public static function bowlStakes(array $table, Rule $rule, array $playing): array
    {
        $out = [];
        foreach (array_keys($playing) as $team) {
            $team = (string) $team;
            $row = $table[$team] ?? null;
            if ($row === null) {
                continue;
            }
            $left = self::gamesLeft($row, $rule);
            $need = $rule->line - $row->wins;
            $inConference = ! str_contains(strtolower($row->group), 'independent');
            if ($inConference && $row->seed !== null && $row->seed <= 2 && $row->played() * 2 >= $rule->seasonGames) {
                $out[$team] = self::fixed($row, $rule, 'high', 'conference_title');
            } elseif ($need <= 0) {
                $out[$team] = self::fixed($row, $rule, 'low', 'bowl_eligible');
            } elseif ($need > $left) {
                $out[$team] = self::fixed($row, $rule, 'none', 'eliminated');
            } else {
                $p = self::winRate($row, $rule);
                $win = self::atLeast($need - 1, $left - 1, $p);
                $loss = self::atLeast($need, $left - 1, $p);
                $out[$team] = self::race($row, $rule, $p * $win + (1 - $p) * $loss, $win, $loss);
            }
        }

        return $out;
    }

    /**
     * The zones ESPN marks on a soccer table, plus the title (first place).
     * A zone that starts in the top half is "top" (finish at or above its
     * last place); a zone that reaches the bottom half is "bottom" (finish
     * above its first place to avoid it).
     *
     * @param  list<Standing>  $group
     * @return list<array{zone: string, label: ?string, lo: int, hi: int}>
     */
    public static function zones(array $group): array
    {
        $size = count($group);
        $ranges = [];
        foreach ($group as $index => $row) {
            if ($row->note === null) {
                continue;
            }
            $rank = $row->rank ?? $index + 1;
            $ranges[$row->note] = [
                min($ranges[$row->note][0] ?? $rank, $rank),
                max($ranges[$row->note][1] ?? $rank, $rank),
            ];
        }
        $zones = [['zone' => 'title', 'label' => null, 'lo' => 1, 'hi' => 1]];
        foreach ($ranges as $label => [$lo, $hi]) {
            if ($lo <= intdiv($size, 2)) {
                if ($hi > 1) {
                    $zones[] = ['zone' => 'top', 'label' => (string) $label, 'lo' => 1, 'hi' => $hi];
                }
            } else {
                $zones[] = ['zone' => 'bottom', 'label' => (string) $label, 'lo' => $lo, 'hi' => $size];
            }
        }

        return $zones;
    }

    /**
     * Soccer: simulate the rest of the season on points (3 for a win, 1 for a
     * draw) and report the zone this game moves the most.
     *
     * @param  array<string, Standing>  $table
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    public static function tableStakes(array $table, Rule $rule, array $playing, ?int $seasonGames = null): array
    {
        $out = [];
        foreach (self::groups($table) as $group) {
            $targets = [];
            foreach ($group as $row) {
                if (array_key_exists($row->teamId, $playing)) {
                    $targets[$row->teamId] = $playing[$row->teamId];
                }
            }
            if ($targets === []) {
                continue;
            }
            $games = $seasonGames ?? 2 * (count($group) - 1);
            $zones = self::zones($group);
            $chances = self::simulateTable($group, $rule, $targets, $zones, $games);
            foreach ($targets as $team => $opponent) {
                $out[(string) $team] = self::tableResult($table[$team], $rule, $zones, $chances[$team], $games);
            }
        }

        return $out;
    }

    /**
     * For each target and zone: [chance now, if win, if loss] of the good
     * outcome (inside a top zone, outside a bottom zone).
     *
     * @param  list<Standing>  $group
     * @param  array<string, ?string>  $targets
     * @param  list<array{zone: string, label: ?string, lo: int, hi: int}>  $zones
     * @return array<string, list<array{0: float, 1: float, 2: float}>>
     */
    public static function simulateTable(array $group, Rule $rule, array $targets, array $zones, int $seasonGames, int $sims = self::SIMULATIONS): array
    {
        $rng = new Rng(self::SEED);
        $ids = [];
        $shape = [];
        $rest = [];
        $points = [];
        foreach ($group as $r) {
            $ids[$r->teamId] = true;
            $half = 0.5 * $rule->priorGames;
            $shape[$r->teamId] = [$r->wins + 0.5 * $r->ties + $half, $r->losses + 0.5 * $r->ties + $half];
            $rest[$r->teamId] = max(0, $seasonGames - $r->played() - (array_key_exists($r->teamId, $targets) ? 1 : 0));
            $points[$r->teamId] = (float) ($r->points ?? 3 * $r->wins + $r->ties);
        }
        // Hits per slot (0 = now, 1 = win today, 2 = loss today), team and zone.
        $hits = [0 => [], 1 => [], 2 => []];
        foreach (array_keys($targets) as $t) {
            foreach ([0, 1, 2] as $slot) {
                $hits[$slot][(string) $t] = array_fill(0, count($zones), 0.0);
            }
        }
        $game = function (float $rate) use ($rng): float {
            $u = $rng->float();
            if ($u < self::DRAW_RATE) {
                return 1.0;
            }

            return $u < self::DRAW_RATE + (1 - self::DRAW_RATE) * $rate ? 3.0 : 0.0;
        };
        $position = function (string $team, array $finals): int {
            $mine = $finals[$team];
            $above = 0;
            foreach ($finals as $value) {
                if ($value > $mine) {
                    $above++;
                }
            }

            return 1 + $above;
        };
        $good = fn (array $zone, int $pos) => $zone['zone'] === 'bottom' ? $pos < $zone['lo'] : $pos <= $zone['hi'];

        for ($s = 0; $s < $sims; $s++) {
            $rate = [];
            foreach ($shape as $team => [$a, $b]) {
                $rate[$team] = $rng->beta($a, $b);
            }
            $base = [];
            foreach ($points as $team => $value) {
                $sum = $value;
                for ($i = 0; $i < $rest[$team]; $i++) {
                    $sum += $game($rate[$team]);
                }
                // A tiny random tiebreak replaces the goal difference.
                $base[(string) $team] = $sum + $rng->float() * 0.01;
            }
            $today = [];
            foreach ($targets as $t => $opponent) {
                if (array_key_exists($t, $today)) {
                    continue;
                }
                $result = $game($rate[$t]);
                $today[$t] = $result;
                if ($opponent !== null && isset($ids[$opponent])) {
                    $today[$opponent] = $result === 1.0 ? 1.0 : 3.0 - $result;
                }
            }
            $finals = [];
            foreach ($base as $team => $value) {
                $finals[$team] = $value + ($today[$team] ?? 0.0);
            }
            foreach ($targets as $t => $opponent) {
                $t = (string) $t;
                $win = $finals;
                $loss = $finals;
                $win[$t] = $base[$t] + 3.0;
                $loss[$t] = $base[$t];
                if ($opponent !== null && isset($ids[$opponent])) {
                    $win[$opponent] = $base[$opponent];
                    $loss[$opponent] = $base[$opponent] + 3.0;
                }
                $positions = [$position($t, $finals), $position($t, $win), $position($t, $loss)];
                foreach ($zones as $z => $zone) {
                    foreach ($positions as $slot => $pos) {
                        if ($good($zone, $pos)) {
                            $hits[$slot][$t][$z] += 1.0;
                        }
                    }
                }
            }
        }
        $out = [];
        foreach (array_keys($targets) as $t) {
            $t = (string) $t;
            $out[$t] = array_map(
                fn (int $z) => [$hits[0][$t][$z] / $sims, $hits[1][$t][$z] / $sims, $hits[2][$t][$z] / $sims],
                array_keys($zones),
            );
        }

        return $out;
    }

    /**
     * @param  list<array{zone: string, label: ?string, lo: int, hi: int}>  $zones
     * @param  list<array{0: float, 1: float, 2: float}>  $chances
     * @return array<string, mixed>
     */
    private static function tableResult(Standing $row, Rule $rule, array $zones, array $chances, int $seasonGames): array
    {
        $best = 0;
        foreach ($chances as $z => [$now, $win, $loss]) {
            if ($win - $loss > $chances[$best][1] - $chances[$best][2]) {
                $best = $z;
            }
        }
        $zone = $zones[$best];
        [$now, $win, $loss] = $chances[$best];
        $leverage = $win - $loss;
        $left = max(0, $seasonGames - $row->played());
        $line = $zone['zone'] === 'bottom' ? $zone['lo'] : $zone['hi'];
        $level = self::levelFor($leverage, $rule);
        if ($leverage < self::OUT_CHANCE) {
            $late = $row->played() >= self::LATE_SEASON_SHARE * $seasonGames;
            [$level, $reason] = $late ? ['none', 'nothing_to_play'] : ['low', 'early_season'];
        } elseif ($level !== 'low') {
            $reason = match ($zone['zone']) {
                'title' => 'title_race',
                'top' => 'qualification_race',
                default => 'relegation_fight',
            };
        } else {
            $reason = self::lowReason($row, $rule, $now, $seasonGames);
        }

        return array_merge(self::fixed($row, $rule, $level, $reason, $line, $left), [
            'chance' => round($now, 3),
            'chance_if_win' => round($win, 3),
            'chance_if_loss' => round($loss, 3),
            'zone' => $zone['zone'],
            'zone_label' => $zone['label'],
        ]);
    }
}
