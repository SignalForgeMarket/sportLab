<?php

namespace App\Analysis;

use App\Analysis\Espn\EspnClient;
use App\Models\EspnBox;

/**
 * Who played and who started in finished games. A finished box score never
 * changes, so each one is read from ESPN once and kept in the database.
 */
class BoxStore
{
    public function __construct(private readonly EspnClient $espn) {}

    /**
     * The box of each event, keyed by event id. A failed read is left out.
     *
     * @param  list<string>  $eventIds
     * @return array<string, array{played: array<string, list<string>>, starters: array<string, list<string>>, athletes: array<string, array{0: string, 1: string, 2: string}>}>
     */
    public function load(League $league, array $eventIds): array
    {
        $eventIds = array_values(array_unique(array_filter($eventIds, fn (string $id) => $id !== '')));
        if ($eventIds === []) {
            return [];
        }
        $out = [];
        EspnBox::query()
            ->where('sport', $league->sport)
            ->whereIn('event_id', $eventIds)
            ->get()
            ->each(function (EspnBox $box) use (&$out) {
                $out[$box->event_id] = [
                    'played' => $box->played,
                    'starters' => $box->starters,
                    'athletes' => $box->athletes,
                ];
            });

        $urls = [];
        foreach ($eventIds as $id) {
            if (! isset($out[$id])) {
                $urls[$id] = $this->espn->site("{$league->sport}/summary?event={$id}");
            }
        }
        // Each summary is shrunk to its box as soon as it is read.
        foreach ($this->espn->many($urls, [Injuries::class, 'box']) as $id => $box) {
            if ($box === null) {
                continue;
            }
            EspnBox::query()->updateOrCreate(
                ['sport' => $league->sport, 'event_id' => (string) $id],
                $box,
            );
            $out[(string) $id] = $box;
        }

        return $out;
    }
}
