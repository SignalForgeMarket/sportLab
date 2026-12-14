<?php

namespace App\Analysis\Kalshi;

use App\Analysis\Support\Day;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Finds the Kalshi event of an ESPN game. Ported from SignalForgeMarket
 * (match_kalshi_to_espn): the event key is the day and both team codes
 * together ("KXNFLGAME-26DEC14PITJAC"), and the two codes must be there as one
 * exact pair. Looking for each code alone can find a short code across the
 * border of the pair (Holy Cross "HC" in MOH|CIN) and open another game.
 *
 * When no code matches, the two names of the event title must be exactly the
 * two ESPN locations ("Towson vs Howard"): college has too many codes to list.
 */
final class GameMatcher
{
    /**
     * The Kalshi codes a team can have in a league, its ESPN one included.
     *
     * @return list<string>
     */
    public static function codes(string $sport, string $abbr): array
    {
        $abbr = mb_strtoupper($abbr);
        // Soccer paths hold a dot, so the list is read whole.
        $codes = ((array) config('kalshi.codes', []))[$sport][$abbr] ?? [];

        return array_values(array_unique([$abbr, ...$codes]));
    }

    /**
     * The event of the game, or null when there is none or more than one.
     *
     * @param  array<string, mixed>  $game  a game of Scoreboard::games()
     * @param  list<array{ticker: string, title: string}>  $events
     * @return array{ticker: string, same_day: bool, home_first: bool}|null
     */
    public static function find(string $sport, array $game, array $events): ?array
    {
        $day = Day::parse($game['start_time']);
        if ($day === null) {
            return null;
        }
        $home = self::codes($sport, $game['home']['abbr']);
        $away = self::codes($sport, $game['away']['abbr']);

        $found = [];
        foreach ($events as $event) {
            $key = self::key($event['ticker']);
            $eventDay = self::day($key);
            if ($eventDay === null) {
                continue;
            }
            // The event day can be the local one of the venue.
            $distance = (int) abs($day->diffInDays($eventDay));
            if ($distance > 1) {
                continue;
            }
            $homeFirst = self::pair($key, $home, $away) ?? self::names($event['title'], $game);
            if ($homeFirst !== null) {
                $found[$distance][] = ['ticker' => $event['ticker'], 'same_day' => $distance === 0, 'home_first' => $homeFirst];
            }
        }
        $best = $found[0] ?? $found[1] ?? [];

        return count($best) === 1 ? $best[0] : null;
    }

    /** "KXNFLTEAMFIRSTTD-26DEC14PITJAC-PIT" → "26DEC14PITJAC". */
    public static function key(string $ticker): string
    {
        return explode('-', strtoupper($ticker))[1] ?? '';
    }

    /** "26DEC14PITJAC" → "PITJAC". */
    public static function teams(string $key): string
    {
        return substr($key, 7);
    }

    private static function day(string $key): ?CarbonImmutable
    {
        if (preg_match('/^(\d{2})([A-Z]{3})(\d{2})/', $key, $m) !== 1) {
            return null;
        }
        $month = array_search($m[2], ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'], true);

        return $month === false ? null : Day::parse(sprintf('20%s-%02d-%s', $m[1], $month + 1, $m[3]));
    }

    /**
     * Whether the home code comes first in the pair, or null when the key is
     * not this pair of teams.
     *
     * @param  list<string>  $home
     * @param  list<string>  $away
     */
    private static function pair(string $key, array $home, array $away): ?bool
    {
        $teams = self::teams($key);
        foreach ($home as $h) {
            foreach ($away as $a) {
                if ($teams === $a.$h) {
                    return false;
                }
                if ($teams === $h.$a) {
                    return true;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private static function names(string $title, array $game): ?bool
    {
        $sides = preg_split('/ (?:vs\.?|at) /i', explode(':', $title)[0]) ?: [];
        $home = self::name((string) ($game['home']['location'] ?? ''));
        $away = self::name((string) ($game['away']['location'] ?? ''));
        // Two teams of one city share the location: the title cannot tell them apart.
        if (count($sides) !== 2 || $home === '' || $away === '' || $home === $away) {
            return null;
        }

        return match ([self::name($sides[0]), self::name($sides[1])]) {
            [$away, $home] => false,
            [$home, $away] => true,
            default => null,
        };
    }

    private static function name(string $name): string
    {
        $name = Str::lower(Str::ascii($name));
        $name = (string) preg_replace('/\bst\.?$/', 'state', trim($name));

        return trim((string) preg_replace('/[^a-z0-9&]+/', ' ', $name));
    }
}
