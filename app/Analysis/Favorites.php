<?php

namespace App\Analysis;

use App\Analysis\Support\Day;
use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The shared favorites: the games any user starred (game_marks), with who
 * starred each one. Every user of the Analysis Center sees all of them.
 */
class Favorites
{
    public function __construct(private readonly AnalysisCenter $center) {}

    /**
     * The favorite games of one day, by league in menu order.
     *
     * @return array{date: string, days: list<array{day: string, games: int}>, leagues: list<array<string, mixed>>, unavailable: int}
     */
    public function day(CarbonImmutable $day, User $viewer): array
    {
        /** @var array<string, array<string, list<array{id: int, name: string, bets: list<array<string, mixed>>}>>> $fans */
        $fans = [];
        $marks = GameMark::query()
            ->with('user:id,name')
            ->where('day', $day->format('Y-m-d'))
            ->orderBy('id')
            ->get();
        foreach ($marks as $mark) {
            $fans[$mark->sport][$mark->espn_id][] = ['id' => $mark->user->id, 'name' => $mark->user->name, 'bets' => $mark->bets()];
        }

        $leagues = [];
        $shown = 0;
        foreach (League::all() as $sport => $league) {
            if (! isset($fans[$sport])) {
                continue;
            }
            try {
                $data = $this->center->day($league, $day, array_map('strval', array_keys($fans[$sport])));
            } catch (Throwable $e) {
                // One league that fails must not hide the favorites of the others.
                Log::warning('Favorites of a league failed', ['sport' => $sport, 'error' => $e->getMessage()]);

                continue;
            }
            if ($data['games'] === []) {
                continue;
            }
            $data['games'] = array_map(function (array $g) use ($fans, $sport, $viewer) {
                $by = $fans[$sport][$g['espn_id']];

                $own = array_search($viewer->id, array_column($by, 'id'), true);

                return $g + [
                    'marked' => $own !== false,
                    'bets' => $own === false ? [] : $by[$own]['bets'],
                    'favorited_by' => $by,
                ];
            }, $data['games']);
            $shown += count($data['games']);
            $leagues[] = $data;
        }

        return [
            'date' => $day->format('Y-m-d'),
            'days' => $this->days(),
            'leagues' => $leagues,
            // Starred games ESPN does not list that day now (a failed read, or a game that moved).
            'unavailable' => array_sum(array_map('count', $fans)) - $shown,
        ];
    }

    /**
     * Give a day to the marks saved before the day was kept.
     *
     * @param  list<string>  $espnIds
     */
    public static function fillDay(League $league, CarbonImmutable $day, array $espnIds): void
    {
        GameMark::query()
            ->where('sport', $league->sport)
            ->whereNull('day')
            ->whereIn('espn_id', $espnIds)
            ->update(['day' => $day->format('Y-m-d')]);
    }

    /**
     * Today and the days ahead that have favorites, with the number of games.
     *
     * @return list<array{day: string, games: int}>
     */
    private function days(): array
    {
        $days = [];
        $games = GameMark::query()
            ->where('day', '>=', Day::today()->format('Y-m-d'))
            ->orderBy('day')
            ->distinct()
            ->get(['day', 'sport', 'espn_id']);
        foreach ($games as $game) {
            $key = (string) $game->day;
            $days[$key] = ($days[$key] ?? 0) + 1;
        }

        return array_map(
            fn (string $key, int $count) => ['day' => $key, 'games' => $count],
            array_keys($days),
            array_values($days),
        );
    }
}
