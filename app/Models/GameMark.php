<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A game one user starred as a favorite. Every user sees the favorites of all
 * the users on the Favorites page.
 *
 * @property int $id
 * @property int $user_id
 * @property string $sport
 * @property string $espn_id
 * @property string|null $day US Eastern day (Y-m-d); null only in older marks
 * @property-read User $user
 */
#[Fillable(['user_id', 'sport', 'espn_id', 'day'])]
class GameMark extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
