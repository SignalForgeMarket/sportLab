<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The Elo of one team. Only the rank is ever shown.
 *
 * @property int $id
 * @property string $sport
 * @property string $team_id
 * @property float $rating
 * @property int $games
 * @property int|null $rank
 * @property int|null $rated_teams
 */
#[Fillable(['sport', 'team_id', 'rating', 'games', 'rank', 'rated_teams'])]
class TeamRating extends Model
{
    protected function casts(): array
    {
        return [
            'rating' => 'float',
            'games' => 'integer',
            'rank' => 'integer',
            'rated_teams' => 'integer',
        ];
    }
}
