<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Finished games of every league, read from ESPN by the history sync.
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 64);
            $table->string('espn_id', 32);
            $table->unsignedSmallInteger('season');
            $table->date('day'); // US Eastern calendar day
            $table->string('home_id', 32);
            $table->string('away_id', 32);
            $table->string('home_abbr', 16)->default('');
            $table->string('away_abbr', 16)->default('');
            $table->unsignedSmallInteger('home_score');
            $table->unsignedSmallInteger('away_score');
            $table->boolean('neutral')->default(false);
            $table->json('home_periods')->nullable();
            $table->json('away_periods')->nullable();
            $table->timestamps();

            $table->unique(['sport', 'espn_id']);
            $table->index(['sport', 'season', 'day']);
            $table->index(['sport', 'home_id']);
            $table->index(['sport', 'away_id']);
        });

        // One row per ESPN read of the history (a week, a day, or a month).
        // A final period is never read again.
        Schema::create('history_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 64);
            $table->string('period', 32);
            $table->boolean('final')->default(false);
            $table->unsignedInteger('games')->default(0);
            $table->timestamp('synced_at');

            $table->unique(['sport', 'period']);
        });

        // The Elo rank of each team, rebuilt after every history sync. The
        // rating itself never leaves the server.
        Schema::create('team_ratings', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 64);
            $table->string('team_id', 32);
            $table->double('rating');
            $table->unsignedInteger('games')->default(0);
            $table->unsignedInteger('rank')->nullable();
            $table->unsignedInteger('rated_teams')->nullable();
            $table->timestamps();

            $table->unique(['sport', 'team_id']);
        });

        // Who played (and who started) in a finished game, with their names. A finished box
        // score never changes, so it is kept for good.
        Schema::create('espn_boxes', function (Blueprint $table) {
            $table->id();
            $table->string('sport', 64);
            $table->string('event_id', 32);
            $table->json('played');
            $table->json('starters');
            // athlete id => [name, position abbreviation, position name]
            $table->json('athletes');
            $table->timestamps();

            $table->unique(['sport', 'event_id']);
        });

        // Games a user marked in the list.
        Schema::create('game_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sport', 64);
            $table->string('espn_id', 32);
            $table->timestamps();

            $table->unique(['user_id', 'sport', 'espn_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_marks');
        Schema::dropIfExists('espn_boxes');
        Schema::dropIfExists('team_ratings');
        Schema::dropIfExists('history_syncs');
        Schema::dropIfExists('games');
    }
};
