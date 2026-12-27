<?php

namespace App\Analysis;

use App\Analysis\Espn\EspnClient;
use App\Analysis\Stakes\GameStakes;
use App\Analysis\Support\Day;
use App\Models\Game;
use App\Models\TeamRating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The Analysis Center: every game of one league on one US Eastern day, read
 * from ESPN and from the stored history, and the detail of one game.
 *
 * Each team row carries home or away, our Elo rank (only the rank, never the
 * rating or a win chance), the record overall and in today's condition, the
 * streak, the last five results, points for and against per game, the most
 * important injury, the days since the last game, and what is at stake.
 * Nothing here places an order.
 */
class AnalysisCenter
{
    /** The sports of the side menu, in menu order; each one has its own page. */
    public const CATEGORIES = ['football', 'basketball', 'hockey', 'soccer'];

    public function __construct(
        private readonly EspnClient $espn,
        private readonly BoxStore $boxes,
    ) {}

    /**
     * The tabs of the page: every league with its label and category.
     *
     * @return list<array{sport: string, label: string, category: string}>
     */
    public static function leagueTabs(?string $category = null): array
    {
        $leagues = array_filter(League::all(), fn (League $l) => $category === null || $l->category() === $category);

        return array_values(array_map(fn (League $l) => [
            'sport' => $l->sport,
            'label' => $l->label(),
            'category' => $l->category(),
        ], $leagues));
    }

    /**
     * The leagues (of one sport, or all) with games on one day, each with how many, and the labels of
     * the leagues whose scoreboard could not be read. It reads only the
     * scoreboards, a few at a time so that their payloads are not all held.
     *
     * @return array{leagues: list<array{sport: string, label: string, category: string, games: int}>, failed: list<string>}
     */
    public function leaguesOn(CarbonImmutable $day, ?string $category = null): array
    {
        $out = [];
        $failed = [];
        $size = max(1, (int) config('analysis.espn.concurrency', 8));
        foreach (array_chunk(self::leagueTabs($category), $size) as $tabs) {
            $urls = [];
            foreach ($tabs as $tab) {
                $league = League::get($tab['sport']);
                $urls[$this->scoreboardKey($league, $day)] = $this->scoreboardUrl($league, $day);
            }
            $boards = $this->espn->cachedMany($urls, (int) config('analysis.ttl.scoreboard'));
            foreach ($tabs as $tab) {
                $board = $boards[$this->scoreboardKey(League::get($tab['sport']), $day)];
                if ($board === null) {
                    $failed[] = $tab['label'];

                    continue;
                }
                $games = count(self::playedOn(Scoreboard::games($board)['games'], $day));
                if ($games > 0) {
                    $out[] = $tab + ['games' => $games];
                }
            }
        }

        return ['leagues' => $out, 'failed' => $failed];
    }

    /**
     * The games of one day. $only keeps just those games (the favorites).
     *
     * @param  list<string>|null  $only  ESPN ids
     * @return array<string, mixed>
     */
    public function day(League $league, CarbonImmutable $day, ?array $only = null): array
    {
        $ctx = $this->context($league, $day, $only);
        $games = array_values(array_filter(
            $ctx['games'],
            fn (array $g) => $only === null || in_array($g['espn_id'], $only, true),
        ));

        return [
            'sport' => $league->sport,
            'league' => $league->label(),
            'category' => $league->category(),
            'periods' => $league->periods(),
            'date' => $day->format('Y-m-d'),
            'season_year' => $ctx['meta']['season_year'],
            'season_type' => $ctx['meta']['season_type'],
            'week' => $ctx['meta']['week'],
            'games' => array_map(fn (array $g) => $this->gameOut($ctx, $g), $games),
        ];
    }

    /**
     * The detail of one game, or null when the game is not on that day.
     *
     * @return array<string, mixed>|null
     */
    public function detail(League $league, CarbonImmutable $day, string $espnId): ?array
    {
        $ctx = $this->context($league, $day, [$espnId]);
        foreach ($ctx['games'] as $game) {
            if ($game['espn_id'] === $espnId) {
                return $this->detailOf($ctx, $day, $game);
            }
        }

        return null;
    }

    /**
     * Every game of one day with its full detail (what the Analyze panel
     * shows), read with one context for the whole day: the export.
     *
     * @return array<string, mixed>
     */
    public function dayWithDetails(League $league, CarbonImmutable $day): array
    {
        $ctx = $this->context($league, $day);
        $games = [];
        foreach ($ctx['games'] as $game) {
            $detail = $this->detailOf($ctx, $day, $game);
            $games[] = $detail['game'] + [
                'detail' => array_diff_key($detail, array_flip(['sport', 'periods', 'game'])),
            ];
        }

        return [
            'sport' => $league->sport,
            'league' => $league->label(),
            'category' => $league->category(),
            'periods' => $league->periods(),
            'date' => $day->format('Y-m-d'),
            'season_year' => $ctx['meta']['season_year'],
            'season_type' => $ctx['meta']['season_type'],
            'week' => $ctx['meta']['week'],
            'games' => $games,
        ];
    }

    /**
     * The detail of one game of the context.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $game
     * @return array<string, mixed>
     */
    private function detailOf(array $ctx, CarbonImmutable $day, array $game): array
    {
        /** @var League $league */
        $league = $ctx['league'];
        $kickoff = Day::parse($game['start_time']);
        $away = $this->gamesOf($ctx, $game['away'], $kickoff);
        $home = $this->gamesOf($ctx, $game['home'], $kickoff);
        $boxes = $this->boxes->load($league, array_merge(
            array_column($away, 'event_id'),
            array_column($home, 'event_id'),
        ));
        $soccer = $league->isSoccer();

        return [
            'sport' => $league->sport,
            'periods' => $league->periods(),
            'game' => $this->gameOut($ctx, $game, $boxes),
            'away_scoring' => Form::scoring($away, false, $league->periods()),
            'home_scoring' => Form::scoring($home, true, $league->periods()),
            'away_injuries' => Injuries::addAbsences($this->injuries($ctx, $game, $game['away'], $boxes), $game['away']['id'], $away, $boxes, $soccer),
            'home_injuries' => Injuries::addAbsences($this->injuries($ctx, $game, $game['home'], $boxes), $game['home']['id'], $home, $boxes, $soccer),
            'head_to_head' => Form::headToHead(
                $this->meetings($league, $game, $day),
                $game['away'],
                $game['home'],
                $kickoff,
                $league->historySeasons(),
            ),
            'away_recent' => Form::recentGames($this->recent($league, $game['away']['id'], $day, $kickoff), $game['away']['id'], $kickoff, $league->tieLetter()),
            'home_recent' => Form::recentGames($this->recent($league, $game['home']['id'], $day, $kickoff), $game['home']['id'], $kickoff, $league->tieLetter()),
            'away_regulars' => $soccer ? Injuries::regulars($game['away']['id'], $away, $boxes) : null,
            'home_regulars' => $soccer ? Injuries::regulars($game['home']['id'], $home, $boxes) : null,
        ];
    }

    /**
     * One game of the scoreboard, without the analysis, or null when ESPN does
     * not list it with that day.
     *
     * @return array<string, mixed>|null
     */
    public function scheduled(League $league, CarbonImmutable $day, string $espnId): ?array
    {
        foreach ($this->scoreboard($league, $day)['games'] as $game) {
            if ($game['espn_id'] === $espnId) {
                return $game;
            }
        }

        return null;
    }

    /**
     * @return array{games: list<array<string, mixed>>, meta: array{season_year: ?int, season_type: ?int, week: ?int, date: ?string}}
     */
    private function scoreboard(League $league, CarbonImmutable $day): array
    {
        return Scoreboard::games($this->espn->cached(
            $this->scoreboardKey($league, $day),
            $this->scoreboardUrl($league, $day),
            (int) config('analysis.ttl.scoreboard'),
        ));
    }

    private function scoreboardKey(League $league, CarbonImmutable $day): string
    {
        return "sb:{$league->sport}:{$day->format('Ymd')}";
    }

    /**
     * Only the games played on the day asked for: ESPN answers any college
     * football day with every bowl of the postseason.
     *
     * @param  list<array<string, mixed>>  $games
     * @return list<array<string, mixed>>
     */
    private static function playedOn(array $games, CarbonImmutable $day): array
    {
        return array_values(array_filter(
            $games,
            fn (array $g) => Day::iso(Day::parse($g['start_time'])) === $day->format('Y-m-d'),
        ));
    }

    public function scoreboardUrl(League $league, CarbonImmutable $day): string
    {
        $date = $day->format('Ymd');
        if ($league->isDaily()) {
            return $this->espn->site("{$league->sport}/scoreboard?dates={$date}&".$league->setting('query'));
        }
        if ($league->isFootball()) {
            $url = "{$league->sport}/scoreboard?limit=500&dates={$date}";
            $groups = $league->setting('groups');

            return $this->espn->site(is_string($groups) && $groups !== '' ? "{$url}&groups={$groups}" : $url);
        }

        return $this->espn->site("{$league->sport}/scoreboard?dates={$date}");
    }

    public function standingsUrl(League $league): string
    {
        $level = in_array($league->stakesRule(), ['nfl', 'nhl'], true) ? '?level=3' : '';

        return $this->espn->standings("{$league->sport}/standings{$level}");
    }

    /**
     * Everything one day needs, read once. $only limits the summaries and
     * depth charts to some games (the detail view, the favorites).
     *
     * @param  list<string>|null  $only  ESPN ids
     * @return array<string, mixed>
     */
    private function context(League $league, CarbonImmutable $day, ?array $only = null): array
    {
        $ttl = (array) config('analysis.ttl');
        $parsed = $this->scoreboard($league, $day);
        $games = self::playedOn($parsed['games'], $day);
        $teamIds = [];
        foreach ($games as $g) {
            $teamIds[] = $g['home']['id'];
            $teamIds[] = $g['away']['id'];
        }
        $teamIds = array_values(array_unique($teamIds));
        $wanted = array_values(array_filter($games, fn (array $g) => $only === null || in_array($g['espn_id'], $only, true)));

        $summaryUrls = [];
        foreach ($wanted as $g) {
            $summaryUrls["sum:{$league->sport}:{$g['espn_id']}"] = $this->espn->site("{$league->sport}/summary?event={$g['espn_id']}");
        }
        $summaries = [];
        foreach ($this->espn->cachedMany($summaryUrls, (int) $ttl['summary'], [self::class, 'trimSummary']) as $key => $summary) {
            $summaries[substr($key, strrpos($key, ':') + 1)] = $summary ?? [];
        }

        $charts = [];
        if ($league->hasDepthChart()) {
            $chartUrls = [];
            foreach ($wanted as $g) {
                foreach ([$g['home']['id'], $g['away']['id']] as $team) {
                    $chartUrls["dc:{$league->sport}:{$team}"] = $this->espn->site("{$league->sport}/teams/{$team}/depthcharts");
                }
            }
            foreach ($this->espn->cachedMany($chartUrls, (int) $ttl['depth_chart'], fn (array $p) => ['chart' => Injuries::parseDepthChart($p)]) as $key => $chart) {
                $charts[substr($key, strrpos($key, ':') + 1)] = $chart === null ? null : (array) $chart['chart'];
            }
        }

        $season = $league->seasonOf($day);
        $history = $teamIds === [] ? collect() : Game::query()
            ->where('sport', $league->sport)
            ->where('season', $season)
            ->where(fn ($q) => $q->whereIn('home_id', $teamIds)->orWhereIn('away_id', $teamIds))
            ->orderByDesc('day')
            ->get();
        $ranks = TeamRating::query()
            ->where('sport', $league->sport)
            ->whereIn('team_id', $teamIds)
            ->get()
            ->keyBy('team_id');

        $units = $teamIds === [] ? ['teams' => 0, 'ranks' => []] : $this->unitRanks($league, $season, $day);

        $playing = [];
        foreach ($games as $g) {
            $playing[$g['home']['id']] = $g['away']['id'];
            $playing[$g['away']['id']] = $g['home']['id'];
        }
        $stakes = $this->stakes($league, $playing, $parsed['meta']['season_type']);

        $ctx = [
            'league' => $league,
            'games' => $games,
            'meta' => $parsed['meta'],
            'history' => $history,
            'ranks' => $ranks,
            'units' => $units,
            'summaries' => $summaries,
            'charts' => $charts,
            'stakes' => $stakes,
            'lineups' => [],
            'regulars' => [],
        ];
        if ($league->isSoccer()) {
            $ctx = $this->soccerLineups($ctx, $wanted);
        }

        return $ctx;
    }

    /**
     * Soccer: the lineups ESPN shows and, for each team with a lineup, its
     * regular starters (from the box scores of its last games).
     *
     * @param  array<string, mixed>  $ctx
     * @param  list<array<string, mixed>>  $wanted
     * @return array<string, mixed>
     */
    private function soccerLineups(array $ctx, array $wanted): array
    {
        $lineups = [];
        $events = [];
        $recent = [];
        foreach ($wanted as $g) {
            foreach (Injuries::lineups($ctx['summaries'][$g['espn_id']] ?? []) as $team => $ids) {
                $lineups[$g['espn_id']][$team] = $ids;
                $side = $g['home']['id'] === (string) $team ? $g['home'] : $g['away'];
                $games = array_slice($this->gamesOf($ctx, $side, Day::parse($g['start_time'])), 0, Injuries::REGULAR_WINDOW);
                $recent[(string) $team] = $games;
                array_push($events, ...array_column($games, 'event_id'));
            }
        }
        if ($events !== []) {
            $boxes = $this->boxes->load($ctx['league'], $events);
            foreach ($recent as $team => $games) {
                $ctx['regulars'][$team] = Injuries::regulars((string) $team, $games, $boxes);
            }
        }
        $ctx['lineups'] = $lineups;

        return $ctx;
    }

    /**
     * @param  array<string, ?string>  $playing
     * @return array<string, array<string, mixed>>
     */
    private function stakes(League $league, array $playing, ?int $seasonType): array
    {
        if ($playing === []) {
            return [];
        }
        $ttl = (array) config('analysis.ttl');
        $standings = $this->espn->cached("st:{$league->sport}", $this->standingsUrl($league), (int) $ttl['standings']);
        if ($standings === null) {
            return [];
        }
        ksort($playing);
        $key = 'stakes:'.$league->sport.':'.$seasonType.':'.md5((string) json_encode($playing)).':'.md5((string) json_encode($standings));
        $seasonGames = $league->setting('season_games');

        return Cache::remember($key, (int) $ttl['stakes'], fn () => GameStakes::forTeams(
            $league->stakesRule(),
            $standings,
            $playing,
            $seasonType,
            is_int($seasonGames) ? $seasonGames : null,
        ));
    }

    /**
     * Keep only the parts of a summary the page reads, so the cache stays small.
     *
     * @param  array<array-key, mixed>  $summary
     * @return array<array-key, mixed>
     */
    public static function trimSummary(array $summary): array
    {
        return array_intersect_key($summary, array_flip(['injuries', 'gameInfo', 'weather', 'rosters']));
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{id: string}  $side
     * @return list<array{day: string, home: bool, own: int, opp: int, own_periods: list<int>, opp_periods: list<int>, event_id: string}>
     */
    private function gamesOf(array $ctx, array $side, ?CarbonImmutable $kickoff): array
    {
        /** @var Collection<int, Game> $history */
        $history = $ctx['history'];

        return Form::teamGames($history, $side['id'], $kickoff);
    }

    /**
     * Every stored game of the two teams in the seasons of the history.
     *
     * @param  array<string, mixed>  $game
     * @return Collection<int, Game>
     */
    private function meetings(League $league, array $game, CarbonImmutable $day): Collection
    {
        $season = $league->seasonOf($day);
        $a = $game['away']['id'];
        $h = $game['home']['id'];

        return Game::query()
            ->where('sport', $league->sport)
            ->whereBetween('season', [$season - $league->historySeasons() + 1, $season])
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('home_id', $h)->where('away_id', $a))
                ->orWhere(fn ($q) => $q->where('home_id', $a)->where('away_id', $h)))
            ->get();
    }

    /**
     * Every ranked team's place in attack and defense this season, from the
     * games played before $day. The teams are the ones our Elo model ranks.
     *
     * @return array{teams: int, ranks: array<string, array{offense: int, defense: int}>}
     */
    private function unitRanks(League $league, int $season, CarbonImmutable $day): array
    {
        $pool = array_values(array_map(
            fn ($id) => (string) $id,
            TeamRating::query()
                ->where('sport', $league->sport)
                ->whereNotNull('rank')
                ->pluck('team_id')
                ->all(),
        ));
        $rows = Game::query()
            ->where('sport', $league->sport)
            ->where('season', $season)
            ->where('day', '<', $day->format('Y-m-d'))
            ->toBase()
            ->get(['home_id', 'away_id', 'home_score', 'away_score'])
            ->map(fn (object $g) => [
                'home_id' => (string) $g->home_id,
                'away_id' => (string) $g->away_id,
                'home_score' => (int) $g->home_score,
                'away_score' => (int) $g->away_score,
            ]);

        return Form::unitRanks($rows, $pool);
    }

    /**
     * One team's last stored games against anyone, from this season and the
     * one before (so a team early in the season still shows five).
     *
     * @return Collection<int, Game>
     */
    private function recent(League $league, string $team, CarbonImmutable $day, ?CarbonImmutable $kickoff, int $count = 5): Collection
    {
        $season = $league->seasonOf($day);

        return Game::query()
            ->where('sport', $league->sport)
            ->whereBetween('season', [$season - 1, $season])
            ->where(fn ($q) => $q->where('home_id', $team)->orWhere('away_id', $team))
            ->when($kickoff !== null, fn ($q) => $q->where('day', '<', $kickoff->format('Y-m-d')))
            ->orderByDesc('day')
            ->limit($count)
            ->get();
    }

    /**
     * One team's injuries: the ESPN injury report, or in soccer the regular
     * starters missing from the lineup.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $game
     * @param  array{id: string}  $side
     * @param  array<string, array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}>|null  $boxes
     * @return list<array<string, mixed>>
     */
    private function injuries(array $ctx, array $game, array $side, ?array $boxes = null): array
    {
        /** @var League $league */
        $league = $ctx['league'];
        if ($league->isSoccer()) {
            $lineup = $ctx['lineups'][$game['espn_id']][$side['id']] ?? null;
            if ($lineup === null) {
                return [];
            }
            $regulars = $ctx['regulars'][$side['id']]
                ?? ($boxes === null ? [] : Injuries::regulars($side['id'], $this->gamesOf($ctx, $side, Day::parse($game['start_time'])), $boxes));

            return Injuries::soccerAbsences($regulars, $lineup);
        }

        return Injuries::parse(
            $ctx['summaries'][$game['espn_id']] ?? [],
            $side['id'],
            $ctx['charts'][$side['id']] ?? null,
            $league->isBasketball(),
        );
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $game
     * @param  array<string, array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}>|null  $boxes
     * @return array<string, mixed>
     */
    private function gameOut(array $ctx, array $game, ?array $boxes = null): array
    {
        /** @var League $league */
        $league = $ctx['league'];

        return [
            'espn_id' => $game['espn_id'],
            'start_time' => $game['start_time'],
            'venue' => $game['venue'],
            'broadcast' => $game['broadcast'],
            'state' => $game['state'],
            'neutral' => $game['neutral'],
            'weather' => $league->isSoccer()
                ? null
                : Weather::parse($ctx['summaries'][$game['espn_id']] ?? [], $game['indoor'], $league->indoorSport()),
            'away' => $this->teamOut($ctx, $game, $game['away'], false, $boxes),
            'home' => $this->teamOut($ctx, $game, $game['home'], true, $boxes),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $game
     * @param  array{id: string, abbr: string, name: string, location: string, record: string, home_record: string, road_record: string}  $side
     * @param  array<string, array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}>|null  $boxes
     * @return array<string, mixed>
     */
    private function teamOut(array $ctx, array $game, array $side, bool $home, ?array $boxes): array
    {
        /** @var League $league */
        $league = $ctx['league'];
        $kickoff = Day::parse($game['start_time']);
        $games = $this->gamesOf($ctx, $side, $kickoff);
        $injuries = $this->injuries($ctx, $game, $side, $boxes);
        $last = $games[0] ?? null;
        $rating = $ctx['ranks']->get($side['id']);
        $tie = $league->tieLetter();
        $condition = $home ? $side['home_record'] : $side['road_record'];
        if ($condition === '') {
            $condition = Form::record(
                array_values(array_filter($games, fn (array $g) => $g['home'] === $home)),
                $league->isSoccer(),
            );
        }
        $lastDay = $last === null ? null : Day::parse($last['day']);

        return [
            'id' => $side['id'],
            'abbr' => $side['abbr'],
            'location' => $side['location'], // GameMatcher reads it in the export
            'name' => $side['name'],
            'home' => $home,
            'elo_rank' => $rating?->rank,
            'rated_teams' => $rating?->rank === null ? null : $rating->rated_teams,
            'record' => $side['record'] !== '' ? $side['record'] : Form::record($games, $league->isSoccer()),
            'condition_record' => $condition,
            'streak' => Form::streak($games, $tie),
            'last_five' => array_map(fn (array $g) => Form::result($g, $tie), array_slice($games, 0, 5)),
            'points_for' => Form::avg(array_column($games, 'own')),
            'points_against' => Form::avg(array_column($games, 'opp')),
            'offense_rank' => $ctx['units']['ranks'][$side['id']]['offense'] ?? null,
            'defense_rank' => $ctx['units']['ranks'][$side['id']]['defense'] ?? null,
            'unit_teams' => isset($ctx['units']['ranks'][$side['id']]) ? $ctx['units']['teams'] : null,
            'rest_days' => $lastDay === null || $kickoff === null ? null : (int) $lastDay->diffInDays($kickoff),
            'last_game' => $last['day'] ?? null,
            'top_injury' => $injuries[0] ?? null,
            'injury_count' => count($injuries),
            'stakes' => $ctx['stakes'][$side['id']] ?? null,
            'lineup_published' => $league->isSoccer()
                ? isset($ctx['lineups'][$game['espn_id']][$side['id']])
                : null,
        ];
    }
}
