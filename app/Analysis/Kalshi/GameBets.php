<?php

namespace App\Analysis\Kalshi;

use App\Analysis\League;
use App\Analysis\Support\Json;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Every open Kalshi bet of one game: the winner, the spreads, the totals, the
 * periods, the players… in groups, with the price of each side.
 *
 * @phpstan-type Bet array{ticker: string, title: string, label: string, team: 'home'|'away'|null, yes: ?float, no: ?float, volume: ?float}
 * @phpstan-type Group array{ticker: string, title: string, bets: list<Bet>}
 * @phpstan-type Found array{ticker: string, home_first: bool, related: list<string>}
 */
class GameBets
{
    /** Events read per request: the biggest ones hold a thousand bets. */
    private const BATCH = 15;

    /** The groups shown first, by the end of their series. */
    private const FIRST = ['GAME', 'SPREAD', 'TOTAL', 'TEAMTOTAL', 'BTTS'];

    /** The other bets about the game or a team in each sport, by the end of their series. */
    private const MORE = [
        'soccer' => ['1HBTTS', '2HBTTS', 'FTTS', 'CORNERS', 'TCORNERS', 'SCORE', '1HSCORE'],
        'football' => ['1HTEAMTOTAL', '1HFT', 'WINMARGIN', 'BOTH', '1HTD', 'FIRSTTDTEAM', 'FG', 'TEAMYDS', 'TEAMSACK', 'DSTTD', 'SFTY', 'OT', 'TIE'],
        'basketball' => ['1HTEAMTOTAL', 'WINMARGIN', 'OT'],
        'hockey' => ['F10G', 'OT'],
    ];

    /** Reads sent at the same time when many games are read. */
    private const POOL = 5;

    public function __construct(private readonly KalshiClient $kalshi) {}

    /**
     * status: ok, not_listed (Kalshi has no open bets for the game),
     * unsupported (no Kalshi series for the league) or unavailable (Kalshi
     * did not answer). "partial" is true when some groups could not be read.
     *
     * @param  array<string, mixed>  $game  a game of Scoreboard::games()
     * @return array{status: string, url: ?string, partial: bool, groups: list<Group>}
     */
    public function forGame(League $league, array $game): array
    {
        $series = self::series($league);
        if ($series === null) {
            return $this->none('unsupported');
        }
        $events = $this->events($series);
        if ($events === null) {
            return $this->none('unavailable');
        }
        $match = GameMatcher::find($league->sport, $game, $events);
        if ($match === null) {
            return $this->none('not_listed');
        }
        $milestone = $this->milestone($match['ticker']);
        if (! $match['same_day']) {
            // The same teams can play on two days in a row: the start must agree.
            if ($milestone === null) {
                return $this->none('unavailable');
            }
            if (! self::sameStart($milestone['start'], (string) $game['start_time'])) {
                return $this->none('not_listed');
            }
        }

        return $this->read($series, $match, $milestone['related'] ?? []);
    }

    /**
     * The bets about the game or a team (teamSeries) of many games of one league, with few reads: the
     * events of several games go in one read, and Kalshi skips the ones it
     * does not have. Same statuses as forGame(). Nothing is cached, so the
     * prices are the ones of this moment.
     *
     * @param  list<array<string, mixed>>  $games  games of Scoreboard::games()
     * @return array<string, array{status: string, url: ?string, partial: bool, groups: list<Group>}> by ESPN id
     */
    public function teamBetsForGames(League $league, array $games): array
    {
        $series = self::series($league);
        $events = $series === null ? null : $this->events($series);
        $out = [];
        $matches = [];
        $reads = [];
        $ends = self::teamSeries($league);
        foreach ($games as $game) {
            $id = (string) $game['espn_id'];
            if ($series === null || $events === null) {
                $out[$id] = $this->none($series === null ? 'unsupported' : 'unavailable');

                continue;
            }
            $match = GameMatcher::find($league->sport, $game, $events);
            $milestone = $match === null || $match['same_day'] ? null : $this->milestone($match['ticker']);
            if ($match !== null && ! $match['same_day'] && $milestone === null) {
                $out[$id] = $this->none('unavailable');
            } elseif ($match === null || ($milestone !== null && ! self::sameStart($milestone['start'], (string) $game['start_time']))) {
                $out[$id] = $this->none('not_listed');
            } else {
                $matches[$id] = $match;
            }
        }
        // The winners and the main lines of every game first, in case a later read fails.
        foreach ($ends as $end) {
            foreach ($matches as $id => $match) {
                $prefix = substr((string) $series, 0, -strlen('GAME'));
                $reads[] = ['game' => (string) $id, 'ticker' => "{$prefix}{$end}-".GameMatcher::key($match['ticker'])];
            }
        }

        $groups = [];
        $failed = [];
        // A few reads at a time: a college day needs dozens, and Kalshi limits bursts.
        foreach (array_chunk(array_chunk($reads, self::BATCH), self::POOL) as $pool) {
            $queries = [];
            foreach ($pool as $i => $chunk) {
                $queries["batch {$i}"] = ['events', ['tickers' => implode(',', array_column($chunk, 'ticker')), 'with_nested_markets' => 'true', 'limit' => 200]];
            }
            $batches = $this->kalshi->many($queries, self::groups(...));
            foreach ($pool as $i => $chunk) {
                $batch = $batches["batch {$i}"];
                if ($batch === null) {
                    $failed += array_fill_keys(array_column($chunk, 'game'), true);
                }
                foreach ($batch ?? [] as $group) {
                    $groups[$group['ticker']] = $group;
                }
            }
        }

        foreach ($matches as $id => $match) {
            $codes = self::sides($match, $groups[$match['ticker']] ?? null);
            $own = [];
            foreach ($reads as $read) {
                if ($read['game'] === (string) $id && isset($groups[$read['ticker']])) {
                    $own[] = self::withTeams($groups[$read['ticker']], $codes);
                }
            }
            $partial = isset($failed[$id]);
            $out[$id] = $own === []
                ? $this->none($partial ? 'unavailable' : 'not_listed')
                : ['status' => 'ok', 'url' => self::eventUrl($match['ticker']), 'partial' => $partial, 'groups' => $own];
        }

        return $out;
    }

    /**
     * The bets our data can say something about, by the end of their series:
     * the full game, each part of it (halves, quarters or hockey periods) and
     * the ones of the sport. Not the players: we have no player statistics.
     *
     * @return list<string>
     */
    private static function teamSeries(League $league): array
    {
        $parts = match ($league->periods()) {
            3 => ['1P', '2P', '3P'],
            4 => ['1H', '2H', '1Q', '2Q', '3Q', '4Q'],
            default => ['1H', '2H'],
        };
        $out = self::FIRST;
        foreach ($parts as $part) {
            array_push($out, $part, "{$part}SPREAD", "{$part}TOTAL");
        }

        return [...$out, ...(self::MORE[$league->category()] ?? [])];
    }

    /** The Kalshi series with the winner of each game of the league. */
    private static function series(League $league): ?string
    {
        // Soccer paths hold a dot, so the list is read whole.
        $series = ((array) config('kalshi.series', []))[$league->sport] ?? null;

        return is_string($series) ? $series : null;
    }

    public static function eventUrl(string $ticker): string
    {
        $ticker = strtolower($ticker);

        return rtrim((string) config('kalshi.web'), '/').'/markets/'.explode('-', $ticker)[0].'/'.$ticker;
    }

    /** The page of the event a market belongs to. */
    public static function marketUrl(string $market): string
    {
        return self::eventUrl(implode('-', array_slice(explode('-', $market), 0, 2)));
    }

    /**
     * The open games of a series.
     *
     * @return list<array{ticker: string, title: string}>|null
     */
    private function events(string $series): ?array
    {
        $key = "kalshi:events:{$series}";
        $hit = Cache::get($key);
        if (is_array($hit)) {
            /** @var list<array{ticker: string, title: string}> $hit */
            return $hit;
        }
        $out = [];
        $cursor = '';
        // A full college basketball day stays far under ten pages of 200.
        for ($page = 0; $page < 10; $page++) {
            $query = ['series_ticker' => $series, 'status' => 'open', 'limit' => 200];
            $payload = $this->kalshi->get('events', $cursor === '' ? $query : $query + ['cursor' => $cursor]);
            if ($payload === null) {
                return null;
            }
            foreach (Json::list($payload['events'] ?? null) as $event) {
                $event = Json::obj($event);
                $ticker = Json::text($event['event_ticker'] ?? null);
                if ($ticker !== null) {
                    $out[] = ['ticker' => $ticker, 'title' => (string) Json::text($event['title'] ?? null)];
                }
            }
            $cursor = (string) Json::text($payload['cursor'] ?? null);
            if ($cursor === '') {
                break;
            }
        }
        Cache::put($key, $out, (int) config('kalshi.ttl.events'));

        return $out;
    }

    /**
     * Kalshi's record of the game: when it starts and every event about it.
     *
     * @return array{start: ?string, related: list<string>}|null
     */
    private function milestone(string $ticker): ?array
    {
        $key = "kalshi:milestone:{$ticker}";
        $hit = Cache::get($key);
        if (is_array($hit)) {
            /** @var array{start: ?string, related: list<string>} $hit */
            return $hit;
        }
        $payload = $this->kalshi->get('milestones', ['limit' => 10, 'related_event_ticker' => $ticker]);
        if ($payload === null) {
            return null;
        }
        $out = ['start' => null, 'related' => []];
        foreach (Json::list($payload['milestones'] ?? null) as $row) {
            $row = Json::obj($row);
            $out['start'] ??= Json::text($row['start_date'] ?? null);
            foreach (Json::list($row['related_event_tickers'] ?? null) as $related) {
                // Only events of this one game, never a combination of games.
                if (is_string($related) && GameMatcher::key($related) === GameMatcher::key($ticker)) {
                    $out['related'][] = $related;
                }
            }
        }
        $out['related'] = array_values(array_unique($out['related']));
        Cache::put($key, $out, (int) config('kalshi.ttl.milestone'));

        return $out;
    }

    /**
     * @param  array{ticker: string, same_day: bool, home_first: bool}  $match
     * @param  list<string>  $related
     * @return array{status: string, url: ?string, partial: bool, groups: list<Group>}
     */
    private function read(string $series, array $match, array $related): array
    {
        $cacheKey = "kalshi:bets:{$match['ticker']}";
        $hit = Cache::get($cacheKey);
        if (is_array($hit)) {
            /** @var array{status: string, url: ?string, partial: bool, groups: list<Group>} $hit */
            return $hit;
        }
        $partial = $related === [];
        if ($partial) {
            // Without the list, the two ladders every league has share the key.
            $prefix = substr($series, 0, -strlen('GAME'));
            $key = GameMatcher::key($match['ticker']);
            $related = ["{$prefix}SPREAD-{$key}", "{$prefix}TOTAL-{$key}"];
        }
        $tickers = array_values(array_unique([$match['ticker'], ...$related]));
        $reads = [];
        foreach (array_chunk($tickers, self::BATCH) as $i => $chunk) {
            $reads["batch {$i}"] = ['events', ['tickers' => implode(',', $chunk), 'with_nested_markets' => 'true', 'limit' => 200]];
        }
        $batches = $this->kalshi->many($reads, self::groups(...));
        $groups = [];
        foreach ($batches as $batch) {
            $partial = $partial || $batch === null;
            foreach ($batch ?? [] as $group) {
                $groups[$group['ticker']] = $group;
            }
        }
        if ($groups === []) {
            return $this->none($partial ? 'unavailable' : 'not_listed');
        }

        $rank = array_flip($tickers);
        $first = array_flip(array_map(fn (string $end) => substr($series, 0, -strlen('GAME')).$end, self::FIRST));
        // The winner and the main lines first; the ladders with every line (hundreds of bets) last.
        $place = function (string $ticker) use ($first, $rank): array {
            $name = explode('-', $ticker)[0];

            return [$first[$name] ?? (str_ends_with($name, 'PRECISE') ? 100 : 99), $rank[$ticker] ?? 999];
        };
        uksort($groups, fn (string $a, string $b) => $place($a) <=> $place($b));

        $codes = self::sides($match, $groups[$match['ticker']] ?? null);
        $out = [
            'status' => 'ok',
            'url' => self::eventUrl($match['ticker']),
            'partial' => $partial,
            'groups' => array_map(fn (array $group) => self::withTeams($group, $codes), array_values($groups)),
        ];
        if (! $partial) {
            Cache::put($cacheKey, $out, (int) config('kalshi.ttl.bets'));
        }

        return $out;
    }

    /**
     * The events of one answer that still have open bets.
     *
     * @param  array<array-key, mixed>  $payload
     * @return list<Group>
     */
    private static function groups(array $payload): array
    {
        $out = [];
        foreach (Json::list($payload['events'] ?? null) as $event) {
            $event = Json::obj($event);
            $ticker = Json::text($event['event_ticker'] ?? null);
            if ($ticker === null) {
                continue;
            }
            $bets = [];
            foreach (Json::list($event['markets'] ?? null) as $market) {
                $market = Json::obj($market);
                $id = Json::text($market['ticker'] ?? null);
                if ($id === null || ($market['status'] ?? null) !== 'active') {
                    continue;
                }
                $title = Json::text($market['title'] ?? null) ?? $id;
                $bets[] = [
                    'ticker' => $id,
                    'title' => $title,
                    'label' => Json::text($market['yes_sub_title'] ?? null) ?? $title,
                    'team' => null,
                    'yes' => self::cents($market['yes_ask_dollars'] ?? null),
                    'no' => self::cents($market['no_ask_dollars'] ?? null),
                    'volume' => Json::float($market['volume_fp'] ?? null),
                ];
            }
            if ($bets !== []) {
                $out[] = ['ticker' => $ticker, 'title' => self::title($ticker, (string) Json::text($event['title'] ?? null)), 'bets' => $bets];
            }
        }

        return $out;
    }

    /** "Pittsburgh vs Jacksonville: Spread" → "Spread"; the game itself → "Winner". */
    private static function title(string $ticker, string $title): string
    {
        $name = trim(explode(':', $title, 2)[1] ?? '');
        $series = explode('-', $ticker)[0];
        if ($name === '') {
            return str_ends_with($series, 'GAME') || $title === '' ? 'Winner' : $title;
        }
        // Kalshi gives these the same title as the plain group.
        if (str_ends_with($series, 'PROT')) {
            return "{$name} (Protected)";
        }

        return str_ends_with($series, 'PRECISE') ? "{$name} (Every line)" : $name;
    }

    /** The price in cents, or null when nobody offers that side now. */
    private static function cents(mixed $dollars): ?float
    {
        $price = Json::float($dollars);

        return $price === null || $price <= 0.0 || $price >= 1.0 ? null : round($price * 100, 2);
    }

    /**
     * The Kalshi code of each team: the winner bets end with it.
     *
     * @param  array{ticker: string, same_day: bool, home_first: bool}  $match
     * @param  Group|null  $winner
     * @return array<string, 'home'|'away'> longest code first
     */
    private static function sides(array $match, ?array $winner): array
    {
        $teams = GameMatcher::teams(GameMatcher::key($match['ticker']));
        $bets = $winner === null ? [] : $winner['bets'];
        $out = [];
        foreach ($bets as $bet) {
            $code = explode('-', $bet['ticker'])[2] ?? '';
            // Both must build the pair: a code can be the start of the other.
            foreach ($bets as $other) {
                $second = explode('-', $other['ticker'])[2] ?? '';
                if ($code !== '' && $second !== '' && $code.$second === $teams) {
                    $out = [$code => $match['home_first'] ? 'home' : 'away', $second => $match['home_first'] ? 'away' : 'home'];
                }
            }
        }
        uksort($out, fn (int|string $a, int|string $b) => strlen((string) $b) <=> strlen((string) $a));

        return $out;
    }

    /**
     * @param  Group  $group
     * @param  array<string, 'home'|'away'>  $codes
     * @return Group
     */
    private static function withTeams(array $group, array $codes): array
    {
        $group['bets'] = array_map(function (array $bet) use ($codes) {
            $parts = explode('-', $bet['ticker'], 3);
            // "Race to 10 points" holds the points before the team.
            $end = (string) preg_replace('/^\d+-/', '', $parts[2] ?? '');
            foreach ($codes as $code => $side) {
                if (str_starts_with($end, (string) $code)) {
                    $bet['team'] = $side;
                    break;
                }
            }

            return $bet;
        }, $group['bets']);

        return $group;
    }

    private static function sameStart(?string $kalshi, string $espn): bool
    {
        if ($kalshi === null) {
            return false;
        }
        try {
            return abs(CarbonImmutable::parse($kalshi)->diffInHours(CarbonImmutable::parse($espn))) <= 12;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{status: string, url: ?string, partial: bool, groups: list<Group>}
     */
    private function none(string $status): array
    {
        return ['status' => $status, 'url' => null, 'partial' => false, 'groups' => []];
    }
}
