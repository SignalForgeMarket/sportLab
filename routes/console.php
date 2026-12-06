<?php

use App\Analysis\League;
use App\Jobs\SyncLeagueHistory;
use Illuminate\Support\Facades\Schedule;

// Keep the game history and the Elo ranks fresh. Each league is its own
// queued job, so one slow league never holds up the others.
Schedule::call(function () {
    foreach (array_keys(League::all()) as $sport) {
        SyncLeagueHistory::dispatch($sport);
    }
})->name('analysis-history-sync')->everyTwoHours()->withoutOverlapping();
