<?php

namespace App\Analysis\Kalshi;

use App\Analysis\League;

/**
 * The market prices of the games in the export: the main Kalshi bets of each
 * game, with the numbers needed to look for value (decimal odds, the chance the
 * market gives, and the chance each side needs to break even after the fee).
 *
 * @phpstan-import-type Bet from GameBets
 * @phpstan-import-type Group from GameBets
 *
 * @phpstan-type Side array{price: float, odds: float, break_even_pct: float}
 * @phpstan-type Line array{ticker: string, bet: string, team: 'home'|'away'|null, yes: Side|null, no: Side|null, implied_pct: ?float, volume: ?float}
 */
class Market
{
    /** Lines of a ladder the market takes as almost decided say nothing. */
    private const LADDER_MIN = 10.0;

    private const LADDER_MAX = 90.0;

    public function __construct(private readonly GameBets $bets) {}

    /**
     * @param  list<array<string, mixed>>  $games  games with espn_id, start_time, home and away
     * @return array<string, array{status: string, as_of: string, url: ?string, partial: bool, groups: list<array{title: string, bets: list<Line>}>}> by ESPN id
     */
    public function forGames(League $league, array $games): array
    {
        $found = $this->bets->mainForGames($league, $games);
        $asOf = now()->toIso8601String();

        return array_map(fn (array $game) => [
            'status' => $game['status'],
            'as_of' => $asOf,
            'url' => $game['url'],
            'partial' => $game['partial'],
            'groups' => array_values(array_filter(
                array_map(self::group(...), $game['groups']),
                fn (array $group) => $group['bets'] !== [],
            )),
        ], $found);
    }

    /**
     * @param  Group  $group
     * @return array{title: string, bets: list<Line>}
     */
    private static function group(array $group): array
    {
        $ladder = preg_match('/(SPREAD|TOTAL)$/', explode('-', $group['ticker'])[0]) === 1;
        $lines = [];
        foreach ($group['bets'] as $bet) {
            $line = self::line($bet);
            $chance = $line['implied_pct'];
            if ($line['yes'] === null && $line['no'] === null) {
                continue;
            }
            if ($ladder && ($chance === null || $chance < self::LADDER_MIN || $chance > self::LADDER_MAX)) {
                continue;
            }
            $lines[] = $line;
        }

        return ['title' => $group['title'], 'bets' => $lines];
    }

    /**
     * @param  Bet  $bet
     * @return Line
     */
    private static function line(array $bet): array
    {
        return [
            'ticker' => $bet['ticker'],
            'bet' => $bet['label'],
            'team' => $bet['team'],
            'yes' => self::side($bet['yes']),
            'no' => self::side($bet['no']),
            // Buying "no" at 41 is selling "yes" at 59.
            'implied_pct' => $bet['yes'] === null || $bet['no'] === null ? null : round(($bet['yes'] + 100 - $bet['no']) / 2, 2),
            'volume' => $bet['volume'],
        ];
    }

    /**
     * @return Side|null
     */
    private static function side(?float $price): ?array
    {
        if ($price === null) {
            return null;
        }
        $fee = (float) config('kalshi.taker_fee') * $price * (100 - $price) / 100;

        return [
            'price' => $price,
            'odds' => round(100 / $price, 2),
            'break_even_pct' => round($price + $fee, 2),
        ];
    }
}
