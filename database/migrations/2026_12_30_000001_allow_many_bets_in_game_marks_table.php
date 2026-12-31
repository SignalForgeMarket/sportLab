<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = ['bet_ticker', 'bet_side', 'bet_group', 'bet_title', 'bet_price'];

    public function up(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            // Every Kalshi bet the user chose for the favorite, as each was then.
            $table->json('bets')->nullable();
        });

        DB::table('game_marks')->whereNotNull('bet_ticker')->orderBy('id')->each(function (object $mark) {
            DB::table('game_marks')->where('id', $mark->id)->update(['bets' => json_encode([[
                'ticker' => $mark->bet_ticker,
                'side' => $mark->bet_side,
                'group' => $mark->bet_group,
                'title' => $mark->bet_title,
                'price' => $mark->bet_price === null ? null : (float) $mark->bet_price,
            ]])]);
        });

        Schema::table('game_marks', function (Blueprint $table) {
            $table->dropColumn(self::OLD);
        });
    }

    /**
     * Back to one bet per favorite: the first one is kept.
     */
    public function down(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            $table->string('bet_ticker', 128)->nullable();
            $table->string('bet_side', 3)->nullable();
            $table->string('bet_group')->nullable();
            $table->string('bet_title')->nullable();
            $table->decimal('bet_price', 5, 2)->nullable();
        });

        DB::table('game_marks')->whereNotNull('bets')->orderBy('id')->each(function (object $mark) {
            $first = json_decode((string) $mark->bets, true)[0] ?? null;
            if (is_array($first)) {
                DB::table('game_marks')->where('id', $mark->id)->update([
                    'bet_ticker' => $first['ticker'] ?? null,
                    'bet_side' => $first['side'] ?? null,
                    'bet_group' => $first['group'] ?? null,
                    'bet_title' => $first['title'] ?? null,
                    'bet_price' => $first['price'] ?? null,
                ]);
            }
        });

        Schema::table('game_marks', function (Blueprint $table) {
            $table->dropColumn('bets');
        });
    }
};
