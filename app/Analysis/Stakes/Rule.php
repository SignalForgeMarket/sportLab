<?php

namespace App\Analysis\Stakes;

/**
 * How the stakes of one league are read.
 *
 * kind: seeds (a number of postseason places per conference), bowl (a win
 * count, college football), conference (a top conference seed, college
 * basketball), or table (a soccer league table with its zones).
 */
final readonly class Rule
{
    public function __construct(
        public string $kind,
        public int $seasonGames,
        public int $line,
        public float $priorGames,
        public float $high,
        public float $medium,
        public bool $divisions = false,
        public int $divisionPlaces = 1,
    ) {}

    public static function for(string $name): ?self
    {
        return match ($name) {
            'nfl' => new self('seeds', 17, 7, 4, 0.15, 0.06, divisions: true),
            'nba' => new self('seeds', 82, 10, 10, 0.06, 0.025),
            // Eight places per conference: the top three of each division and
            // two wild cards. An overtime loss counts as half a win.
            'nhl' => new self('seeds', 82, 8, 10, 0.06, 0.025, divisions: true, divisionPlaces: 3),
            // The race for a top-four conference seed over 18 conference games.
            'ncaab' => new self('conference', 18, 4, 6, 0.15, 0.06),
            'bowl' => new self('bowl', 12, 6, 4, 0.25, 0.10),
            // Soccer: the season length comes from the league (or the table size).
            'table' => new self('table', 0, 1, 6, 0.15, 0.06),
            default => null,
        };
    }
}
