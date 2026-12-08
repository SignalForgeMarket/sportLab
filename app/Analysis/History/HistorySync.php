<?php

namespace App\Analysis\History;

use App\Analysis\Elo\Elo;
use App\Analysis\Espn\EspnClient;
use App\Analysis\League;
use App\Analysis\Scoreboard;
use App\Analysis\Support\Day;
use App\Models\Game;
use App\Models\HistorySync as SyncRow;
use App\Models\TeamRating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the game history of a league in the database and rebuilds its Elo
 * ranks. ESPN is read one period at a time: a football week, a day (NBA, NHL,
 * college basketball), or a month (soccer). A period that can no longer
 * change (a past season, or a day/month before yesterday) is marked final
 * and never read again, so a run after the first one reads only a few pages.
 */
class HistorySync
{
    private const FOOTBALL_LIMIT = 500; // ESPN truncates a college week at limit=1000

    private const REGULAR_SEASON = 2;

    private const POSTSEASON = 3;

    public function __construct(private readonly EspnClient $espn) {}

    /**
     * Read the missing periods, store their games, and rebuild the ranks.
     *
     * @return array{periods: int, games: int, teams: int}
     */
    public function sync(League $league, ?CarbonImmutable $today = null): array
    {
        $today ??= Day::today();
        $final = SyncRow::query()
            ->where('sport', $league->sport)
            ->where('final', true)
            ->pluck('period')
            ->flip();
        $todo = array_filter(
            $this->periods($league, $today),
            fn (array $p) => ! $final->has($p['period']),
        );

        $read = 0;
        $stored = 0;
        foreach (array_chunk($todo, 32) as $chunk) {
            $urls = [];
            foreach ($chunk as $p) {
                $urls[$p['period']] = $p['url'];
            }
            // Each scoreboard is shrunk to its results as soon as it is read.
            $results = $this->espn->many($urls, fn (array $payload) => Scoreboard::results($payload, $league));
            foreach ($chunk as $p) {
                $games = $results[$p['period']] ?? null;
                if ($games === null) {
                    continue; // a failed read is tried again next time
                }
                $stored += $this->store($league, $p['season'], $games);
                SyncRow::query()->updateOrCreate(
                    ['sport' => $league->sport, 'period' => $p['period']],
                    ['final' => $p['final'], 'games' => count($games), 'synced_at' => now()],
                );
                $read++;
            }
        }

        $teams = $this->rebuildRatings($league, $today);

        return ['periods' => $read, 'games' => $stored, 'teams' => $teams];
    }

    /**
     * Every period of the history of a league, oldest first.
     *
     * @return list<array{period: string, url: string, season: int, final: bool}>
     */
    public function periods(League $league, CarbonImmutable $today): array
    {
        return match ($league->family()) {
            'football' => $this->footballPeriods($league, $today),
            'daily' => $this->dailyPeriods($league, $today),
            default => $this->soccerPeriods($league, $today),
        };
    }

    /**
     * The seasons of the history, oldest first, as [season, first day, last day].
     *
     * @return list<array{0: int, 1: CarbonImmutable, 2: CarbonImmutable}>
     */
    public function seasonWindows(League $league, CarbonImmutable $today): array
    {
        $current = $league->seasonOf($today);
        $out = [];
        for ($season = $current - $league->historySeasons() + 1; $season <= $current; $season++) {
            if ($league->isDaily()) {
                [$om, $od] = $league->dailyOpen();
                [$cm, $cd] = $league->dailyClose();
                $start = CarbonImmutable::create($season, $om, $od, 0, 0, 0, Day::tz());
                $end = CarbonImmutable::create($season + 1, $cm, $cd, 0, 0, 0, Day::tz());
            } elseif ($league->isSoccer()) {
                $month = $league->soccerStartMonth();
                $start = CarbonImmutable::create($season, $month, 1, 0, 0, 0, Day::tz());
                $end = $start->addYear()->subDay();
            } else {
                $start = CarbonImmutable::create($season, 3, 1, 0, 0, 0, Day::tz());
                $end = $start->addYear()->subDay();
            }
            if ($start === null || $end === null || $start->gt($today)) {
                continue;
            }
            $out[] = [$season, $start, $end->min($today)];
        }

        return $out;
    }

    /**
     * @return list<array{period: string, url: string, season: int, final: bool}>
     */
    private function footballPeriods(League $league, CarbonImmutable $today): array
    {
        $current = $league->seasonOf($today);
        $groups = $league->setting('groups');
        $weeks = [];
        for ($w = 1; $w <= (int) $league->setting('regular_weeks'); $w++) {
            $weeks[] = [self::REGULAR_SEASON, $w];
        }
        for ($w = 1; $w <= (int) $league->setting('postseason_weeks'); $w++) {
            $weeks[] = [self::POSTSEASON, $w];
        }
        $out = [];
        for ($season = $current - $league->historySeasons() + 1; $season <= $current; $season++) {
            foreach ($weeks as [$type, $week]) {
                $url = $this->espn->site("{$league->sport}/scoreboard?dates={$season}&seasontype={$type}&week={$week}&limit=".self::FOOTBALL_LIMIT);
                if (is_string($groups) && $groups !== '') {
                    $url .= "&groups={$groups}";
                }
                $out[] = [
                    'period' => "w:{$season}:{$type}:{$week}",
                    'url' => $url,
                    'season' => $season,
                    // A past season never changes again.
                    'final' => $season < $current,
                ];
            }
        }

        return $out;
    }

    /**
     * @return list<array{period: string, url: string, season: int, final: bool}>
     */
    private function dailyPeriods(League $league, CarbonImmutable $today): array
    {
        $query = (string) $league->setting('query');
        $out = [];
        foreach ($this->seasonWindows($league, $today) as [$season, $start, $end]) {
            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $out[] = [
                    'period' => 'd:'.$day->format('Y-m-d'),
                    'url' => $this->espn->site("{$league->sport}/scoreboard?dates={$day->format('Ymd')}&{$query}"),
                    'season' => $season,
                    // A day before yesterday is over.
                    'final' => $day->lt($today->subDay()),
                ];
            }
        }

        return $out;
    }

    /**
     * @return list<array{period: string, url: string, season: int, final: bool}>
     */
    private function soccerPeriods(League $league, CarbonImmutable $today): array
    {
        $out = [];
        foreach ($this->seasonWindows($league, $today) as [$season, $start, $end]) {
            for ($month = $start->startOfMonth(); $month->lte($end); $month = $month->addMonth()) {
                $out[] = [
                    'period' => 'm:'.$month->format('Ym'),
                    // ESPN answers a "YYYYMM" month for soccer (a day range fails).
                    'url' => $this->espn->site("{$league->sport}/scoreboard?dates={$month->format('Ym')}&limit=500"),
                    'season' => $season,
                    'final' => $month->endOfMonth()->lt($today->subDay()),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{espn_id: string, day: string, home_id: string, away_id: string, home_abbr: string, away_abbr: string, home_score: int, away_score: int, neutral: bool, home_periods: list<int>, away_periods: list<int>}>  $games
     */
    private function store(League $league, int $season, array $games): int
    {
        if ($games === []) {
            return 0;
        }
        $now = now();
        $rows = array_map(fn (array $g) => [
            'sport' => $league->sport,
            'espn_id' => $g['espn_id'],
            'season' => $season,
            'day' => $g['day'],
            'home_id' => $g['home_id'],
            'away_id' => $g['away_id'],
            'home_abbr' => $g['home_abbr'],
            'away_abbr' => $g['away_abbr'],
            'home_score' => $g['home_score'],
            'away_score' => $g['away_score'],
            'neutral' => $g['neutral'],
            'home_periods' => json_encode($g['home_periods']),
            'away_periods' => json_encode($g['away_periods']),
            'created_at' => $now,
            'updated_at' => $now,
        ], $games);
        Game::query()->upsert(
            $rows,
            ['sport', 'espn_id'],
            ['season', 'day', 'home_id', 'away_id', 'home_abbr', 'away_abbr', 'home_score',
                'away_score', 'neutral', 'home_periods', 'away_periods', 'updated_at'],
        );

        return count($rows);
    }

    /**
     * Rebuild every team's Elo from the stored history.
     */
    public function rebuildRatings(League $league, CarbonImmutable $today): int
    {
        $current = $league->seasonOf($today);
        $first = $current - $league->historySeasons() + 1;
        $seasons = [];
        for ($season = $first; $season <= $current; $season++) {
            $seasons[$season] = [];
        }
        Game::query()
            ->where('sport', $league->sport)
            ->whereBetween('season', [$first, $current])
            ->orderBy('day')
            ->get(['season', 'day', 'home_id', 'away_id', 'home_score', 'away_score', 'neutral'])
            ->each(function (Game $g) use (&$seasons) {
                $seasons[$g->season][] = [
                    'home_id' => $g->home_id,
                    'away_id' => $g->away_id,
                    'home_score' => $g->home_score,
                    'away_score' => $g->away_score,
                    'neutral' => $g->neutral,
                    'day' => $g->day->format('Y-m-d'),
                ];
            });
        $ratings = Elo::rate($league, array_values($seasons));

        DB::transaction(function () use ($league, $ratings) {
            TeamRating::query()->where('sport', $league->sport)->delete();
            $now = now();
            $rows = [];
            foreach ($ratings as $team => $r) {
                $rows[] = [
                    'sport' => $league->sport,
                    'team_id' => $team,
                    'rating' => $r['rating'],
                    'games' => $r['games'],
                    'rank' => $r['rank'],
                    'rated_teams' => $r['rated'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                TeamRating::query()->insert($chunk);
            }
        });

        return count($ratings);
    }
}
