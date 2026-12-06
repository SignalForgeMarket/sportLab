<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One ESPN read of the history: a week, a day, or a month of one league.
 *
 * @property int $id
 * @property string $sport
 * @property string $period
 * @property bool $final
 * @property int $games
 * @property Carbon $synced_at
 */
#[Fillable(['sport', 'period', 'final', 'games', 'synced_at'])]
class HistorySync extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'final' => 'boolean',
            'games' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
