<?php

namespace App\Jobs;

use App\Analysis\History\HistorySync;
use App\Analysis\League;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Read the missing history of one league from ESPN and rebuild its Elo ranks.
 */
class SyncLeagueHistory implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** The first run of a league can read hundreds of ESPN pages. */
    public int $timeout = 1800;

    public int $tries = 2;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $sport) {}

    public function uniqueId(): string
    {
        return $this->sport;
    }

    public function handle(HistorySync $sync): void
    {
        $league = League::find($this->sport);
        if ($league === null) {
            return;
        }
        $result = $sync->sync($league);
        Log::info('Analysis history synced', ['sport' => $this->sport] + $result);
    }
}
