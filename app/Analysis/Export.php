<?php

namespace App\Analysis;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Everything the Analysis Center knows about one day, in one JSON document:
 * every game of the chosen leagues with its full detail, and a glossary so
 * that a reader (a person or an AI) can tell what each field means.
 */
class Export
{
    public function __construct(private readonly AnalysisCenter $center) {}

    /**
     * @param  list<League>  $leagues
     * @param  array<string, array<string, true>>  $marks  sport => espn_id => true
     * @return array<string, mixed>
     */
    public function build(array $leagues, CarbonImmutable $day, array $marks = []): array
    {
        $out = [];
        $empty = [];
        $failed = [];
        foreach ($leagues as $league) {
            try {
                $data = $this->center->dayWithDetails($league, $day);
            } catch (Throwable $e) {
                Log::warning('Export of a league failed', ['sport' => $league->sport, 'error' => $e->getMessage()]);
                $failed[] = $league->label();

                continue;
            }
            if ($data['games'] === []) {
                $empty[] = $league->label();

                continue;
            }
            $marked = $marks[$league->sport] ?? [];
            $data['games'] = array_map(
                fn (array $g) => $g + ['marked' => isset($marked[$g['espn_id']])],
                $data['games'],
            );
            $out[] = $data;
        }

        return [
            'about' => self::about(),
            'date' => $day->format('Y-m-d'),
            'generated_at' => now()->toIso8601String(),
            'games_count' => array_sum(array_map(fn (array $l) => count($l['games']), $out)),
            'leagues' => $out,
            'leagues_without_games' => $empty,
            'leagues_failed' => $failed,
        ];
    }

    /**
     * What the document is and what each field means.
     *
     * @return array<string, mixed>
     */
    public static function about(): array
    {
        return [
            'source' => 'Analysis Center: ESPN public data (scoreboard, summaries, standings, depth charts) and our stored history of finished games. It does not place bets and it does not predict results.',
            'day' => 'One US Eastern calendar day. Times are ISO 8601 in UTC.',
            'structure' => 'leagues[] → games[]. Each game has away and home team rows (the same as the list) and a detail object (the same as the Analyze panel).',
            'glossary' => [
                'game.state' => 'pre (not started), in (live) or post (finished).',
                'game.neutral' => 'True when the game is played at a neutral site.',
                'game.weather' => 'Forecast for outdoor games (football): temperature_f, gust_mph, precipitation_pct, and impact (high, medium, low) on scoring. Null in soccer.',
                'game.marked' => 'The user starred this game.',
                'team.home' => 'True for the home team.',
                'team.elo_rank' => 'Place in our Elo model of the league (1 is the strongest), out of rated_teams. Only the rank is shared, never the rating.',
                'team.record' => 'Season record: wins-losses (ties last when there are some). Soccer: wins-draws-losses.',
                'team.condition_record' => 'Record at home for the home team, on the road for the away team.',
                'team.streak' => 'Current run of equal results, e.g. W3 (three wins). L = loss, T = tie, D = draw (soccer).',
                'team.last_five' => 'Results of the last five games, newest first.',
                'team.points_for / points_against' => 'Average points (goals in soccer) scored and allowed per game this season.',
                'team.offense_rank / defense_rank' => 'Place in the league in attack (most points for per game is 1) and in defense (fewest points against per game is 1), out of unit_teams.',
                'team.rest_days' => 'Days since the team\'s last game.',
                'team.top_injury / injury_count' => 'The most important injury and how many are listed (soccer: regular starters missing from the published lineup).',
                'team.stakes' => 'How much this game matters to the team, from a seeded simulation of the rest of the season. level: high, medium, low or none. chance: chance now of reaching the line (playoffs, seed, zone); chance_if_win / chance_if_loss: the same chance after a win or a loss. In soccer zone/zone_label name the table zone this game moves the most.',
                'team.lineup_published' => 'Soccer only: whether ESPN has published the starting lineup.',
                'detail.away_scoring / home_scoring' => 'Average points per period: season, last_five and condition (home or road games only). quarters_for/against hold one value per period (quarters, hockey periods, or halves); game_for/against are full games.',
                'detail.away_injuries / home_injuries' => 'Every injury: status_kind (out, ir, doubtful, questionable, other), importance (high, medium, low) from the depth chart, role (starter, backup, depth), last_played, games_missed and record_without (the team\'s record in the games the player missed).',
                'detail.head_to_head' => 'Earlier meetings of the two teams in the seasons read: wins of each side, ties, and each meeting with its score.',
                'detail.away_recent / home_recent' => 'The team\'s last five games against anyone (this season and the one before): date, home or away, opponent, score (own-opp) and result.',
                'detail.away_regulars / home_regulars' => 'Soccer only: regular starters (3 or more starts in the last 5 games) and their starts.',
            ],
            'notes' => [
                'A null value means the data is not available (not that it is zero).',
                'Early in a season the averages and ranks rest on few games.',
            ],
        ];
    }
}
