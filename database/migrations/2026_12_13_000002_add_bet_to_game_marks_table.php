<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            // The Kalshi bet the user chose for the favorite, as it was then.
            $table->string('bet_ticker', 128)->nullable();
            $table->string('bet_side', 3)->nullable();
            $table->string('bet_group')->nullable();
            $table->string('bet_title')->nullable();
            $table->decimal('bet_price', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_marks', function (Blueprint $table) {
            $table->dropColumn(['bet_ticker', 'bet_side', 'bet_group', 'bet_title', 'bet_price']);
        });
    }
};
