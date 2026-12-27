<?php

namespace App\Analysis\Kalshi;

use App\Analysis\League;

/**
 * The market prices of the games in the export: the Kalshi bets about each
 * game or its teams (not the players), with the numbers needed to look for value (decimal odds, the chance the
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
    /** Groups with many lines, by the end of their series. */
    private const LADDERS = '/(SPREAD|TOTAL|SCORE|CORNERS|WINMARGIN|1HFT|1HTD|FG|TEAMYDS|TEAMSACK)$/';

    /** Lines of a ladder the market takes as almost decided say nothing. */
    private const LADDER_MIN = 10.0;

    private const LADDER_MAX = 90.0;

    /**
     * The spreads and totals of one part of the game keep only the lines near
     * the middle: there are dozens, and the file has to fit in an AI chat.
     */
    private const PART_LADDERS = '/[1-4][HQP](SPREAD|TOTAL|TEAMTOTAL)$/';

    private const PART_MIN = 25.0;

    private const PART_MAX = 75.0;

    public function __construct(private readonly GameBets $bets) {}

    /**
     * @param  list<array<string, mixed>>  $games  games with espn_id, start_time, home and away
     * @return array<string, array{status: string, as_of: string, url: ?string, partial: bool, groups: list<array{title: string, bets: list<Line>}>}> by ESPN id
     */
    public function forGames(League $league, array $games): array
    {
        $found = $this->bets->teamBetsForGames($league, $games);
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
        $series = explode('-', $group['ticker'])[0];
        $ladder = preg_match(self::LADDERS, $series) === 1;
        $part = preg_match(self::PART_LADDERS, $series) === 1;
        $min = $part ? self::PART_MIN : self::LADDER_MIN;
        $max = $part ? self::PART_MAX : self::LADDER_MAX;
        $lines = [];
        foreach ($group['bets'] as $bet) {
            $line = self::line($bet);
            $chance = $line['implied_pct'];
            if ($line['yes'] === null && $line['no'] === null) {
                continue;
            }
            if ($ladder && ($chance === null || $chance < $min || $chance > $max)) {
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
