<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A finished game of the history (one row per ESPN event).
 *
 * @property int $id
 * @property string $sport
 * @property string $espn_id
 * @property int $season
 * @property Carbon $day
 * @property string $home_id
 * @property string $away_id
 * @property string $home_abbr
 * @property string $away_abbr
 * @property int $home_score
 * @property int $away_score
 * @property bool $neutral
 * @property list<int>|null $home_periods
 * @property list<int>|null $away_periods
 */
#[Fillable([
    'sport', 'espn_id', 'season', 'day', 'home_id', 'away_id', 'home_abbr', 'away_abbr',
    'home_score', 'away_score', 'neutral', 'home_periods', 'away_periods',
])]
class Game extends Model
{
    protected function casts(): array
    {
        return [
            'day' => 'date',
            'season' => 'integer',
            'home_score' => 'integer',
            'away_score' => 'integer',
            'neutral' => 'boolean',
            'home_periods' => 'array',
            'away_periods' => 'array',
        ];
    }
}
