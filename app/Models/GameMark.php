<?php

namespace App\Models;

use App\Analysis\Kalshi\GameBets;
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
 * @property string|null $bet_ticker the Kalshi market the user chose
 * @property string|null $bet_side yes or no
 * @property string|null $bet_group
 * @property string|null $bet_title
 * @property string|null $bet_price cents when it was chosen; null when nobody offered that side
 * @property-read User $user
 */
#[Fillable(['user_id', 'sport', 'espn_id', 'day', 'bet_ticker', 'bet_side', 'bet_group', 'bet_title', 'bet_price'])]
class GameMark extends Model
{
    public const BET = ['bet_ticker', 'bet_side', 'bet_group', 'bet_title', 'bet_price'];

    /**
     * The bet chosen for this favorite, as the pages read it.
     *
     * @return array{ticker: string, side: ?string, group: ?string, title: ?string, price: ?float, url: string}|null
     */
    public function bet(): ?array
    {
        if ($this->bet_ticker === null) {
            return null;
        }

        return [
            'ticker' => $this->bet_ticker,
            'side' => $this->bet_side,
            'group' => $this->bet_group,
            'title' => $this->bet_title,
            'price' => $this->bet_price === null ? null : (float) $this->bet_price,
            'url' => GameBets::marketUrl($this->bet_ticker),
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
