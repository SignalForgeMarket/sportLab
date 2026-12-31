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
 * @property list<array{ticker: string, side: ?string, group: ?string, title: ?string, price: ?float}>|null $bets the Kalshi bets the user chose, in the order chosen; price is cents when it was chosen, null when nobody offered that side
 * @property-read User $user
 */
#[Fillable(['user_id', 'sport', 'espn_id', 'day', 'bets'])]
class GameMark extends Model
{
    /**
     * The bets chosen for this favorite, as the pages read them.
     *
     * @return list<array{ticker: string, side: ?string, group: ?string, title: ?string, price: ?float, url: string}>
     */
    public function bets(): array
    {
        return array_map(fn (array $bet) => [
            'ticker' => (string) $bet['ticker'],
            'side' => $bet['side'] ?? null,
            'group' => $bet['group'] ?? null,
            'title' => $bet['title'] ?? null,
            'price' => isset($bet['price']) ? (float) $bet['price'] : null,
            'url' => GameBets::marketUrl((string) $bet['ticker']),
        ], $this->bets ?? []);
    }

    /**
     * Add a bet. A market holds one bet: choosing its other side replaces it
     * in its place.
     *
     * @param  array{ticker: string, side: string, group: string, title: string, price: ?float}  $bet
     */
    public function addBet(array $bet): void
    {
        $bets = $this->bets ?? [];
        $at = array_search($bet['ticker'], array_column($bets, 'ticker'), true);
        if ($at === false) {
            $bets[] = $bet;
        } else {
            $bets[$at] = $bet;
        }
        $this->bets = $bets;
    }

    /**
     * Forget one bet, or all of them without a ticker.
     */
    public function removeBet(?string $ticker = null): void
    {
        $bets = $ticker === null ? [] : array_values(array_filter(
            $this->bets ?? [],
            fn (array $bet) => $bet['ticker'] !== $ticker,
        ));
        $this->bets = $bets === [] ? null : $bets;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['bets' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
