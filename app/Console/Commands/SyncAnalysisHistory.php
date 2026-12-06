<?php

namespace App\Console\Commands;

use App\Analysis\History\HistorySync;
use App\Analysis\League;
use App\Jobs\SyncLeagueHistory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('analysis:sync {sport?* : League paths such as football/nfl; all leagues when empty} {--now : Run here instead of on the queue}')]
#[Description('Read the game history of the Analysis Center leagues from ESPN and rebuild the Elo ranks')]
class SyncAnalysisHistory extends Command
{
    public function handle(HistorySync $sync): int
    {
        /** @var list<string> $wanted */
        $wanted = (array) $this->argument('sport');
        $leagues = $wanted === [] ? League::all() : [];
        foreach ($wanted as $sport) {
            $league = League::find($sport);
            if ($league === null) {
                $this->error("Unknown league: {$sport}");

                return self::FAILURE;
            }
            $leagues[$sport] = $league;
        }

        foreach ($leagues as $league) {
            if ($this->option('now')) {
                $result = $sync->sync($league);
                $this->info("{$league->sport}: {$result['periods']} pages, {$result['games']} games, {$result['teams']} teams");
            } else {
                SyncLeagueHistory::dispatch($league->sport);
                $this->info("{$league->sport}: queued");
            }
        }

        return self::SUCCESS;
    }
}
