<?php

namespace App\Console\Commands;

use App\Analysis\Espn\EspnClient;
use App\Analysis\Support\Day;
use App\Analysis\Support\Json;
use App\Models\GameMark;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * College football lists once showed every bowl on any day, so a star kept
 * the day picked on the page instead of the day of the game.
 */
#[Signature('analysis:fix-favorite-days {--dry-run : Only show the changes}')]
#[Description('Correct the day of the college football favorites with the date ESPN gives each game')]
class FixFavoriteDays extends Command
{
    private const SPORT = 'football/college-football';

    public function handle(EspnClient $espn): int
    {
        $marks = GameMark::query()->where('sport', self::SPORT)->orderBy('id')->get();
        $urls = [];
        foreach ($marks as $mark) {
            $urls['g'.$mark->espn_id] = $espn->site(self::SPORT."/summary?event={$mark->espn_id}");
        }
        $days = $espn->many($urls, function (array $summary): ?string {
            $header = Json::obj($summary['header'] ?? null);
            $game = Json::obj(Json::list($header['competitions'] ?? null)[0] ?? null);

            return Day::iso(Day::parse(Json::text($game['date'] ?? null)));
        });

        $fixed = 0;
        $unread = 0;
        foreach ($marks as $mark) {
            $day = $days['g'.$mark->espn_id];
            if ($day === null) {
                $unread++;
                $this->warn("Game {$mark->espn_id}: ESPN gave no date, left as it is.");
            } elseif ($mark->day === null || substr($mark->day, 0, 10) !== $day) {
                $fixed++;
                $this->line("Game {$mark->espn_id}: ".($mark->day ?? 'no day')." -> {$day}");
                if (! $this->option('dry-run')) {
                    $mark->update(['day' => $day]);
                }
            }
        }
        $verb = $this->option('dry-run') ? 'to correct' : 'corrected';
        $this->info("{$marks->count()} favorites read, {$fixed} {$verb}, {$unread} without a date.");

        return $unread === 0 ? self::SUCCESS : self::FAILURE;
    }
}
