<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            // US Eastern calendar day of the game: the Favorites page reads by day.
            $table->date('day')->nullable()->index();
        });

        // Earlier marks of finished games take the day from the history. The
        // others take it the next time their day is listed (Favorites::fillDay).
        DB::table('game_marks')->whereNull('day')->eachById(function (object $mark) {
            $day = DB::table('games')
                ->where('sport', $mark->sport)
                ->where('espn_id', $mark->espn_id)
                ->value('day');
            if ($day !== null) {
                DB::table('game_marks')->where('id', $mark->id)->update(['day' => substr((string) $day, 0, 10)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            $table->dropIndex(['day']);
            $table->dropColumn('day');
        });
    }
};
