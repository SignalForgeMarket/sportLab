<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A game one user marked in the Analysis Center list.
 *
 * @property int $id
 * @property int $user_id
 * @property string $sport
 * @property string $espn_id
 */
#[Fillable(['user_id', 'sport', 'espn_id'])]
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
