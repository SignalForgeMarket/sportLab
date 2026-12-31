<?php

namespace App\Http\Controllers;

use App\Analysis\AnalysisCenter;
use App\Analysis\Kalshi\GameBets;
use App\Analysis\League;
use App\Analysis\Support\Day;
use App\Models\GameMark;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The Kalshi bets of a favorite game, and the ones the user chose. A choice
 * is only a note in this application: the user places the bets on Kalshi.
 */
class GameBetController extends Controller
{
    public function __construct(
        private readonly AnalysisCenter $center,
        private readonly GameBets $bets,
    ) {}

    /**
     * GET /analysis/bets?sport=&day=&espn_id= — every open bet of one game.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json($this->read($request)['bets']);
    }

    /**
     * POST /analysis/bets — choose a bet; the ones already chosen for the game
     * stay, and the other side of the same market replaces it. The game
     * becomes a favorite if it is not one yet. The text and the price are the
     * ones Kalshi gives now.
     */
    public function store(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'ticker' => ['required', 'string', 'max:128'],
            'side' => ['required', 'in:yes,no'],
        ]);
        ['sport' => $sport, 'espn_id' => $espnId, 'day' => $day, 'bets' => $bets] = $this->read($request);
        foreach ($bets['groups'] as $group) {
            foreach ($group['bets'] as $bet) {
                if ($bet['ticker'] === $choice['ticker']) {
                    $mark = GameMark::query()->firstOrNew(
                        ['user_id' => $this->user($request)->id, 'sport' => $sport, 'espn_id' => $espnId],
                    );
                    $mark->day = $day;
                    $mark->addBet([
                        'ticker' => $bet['ticker'],
                        'side' => $choice['side'],
                        'group' => Str::limit($group['title'], 250),
                        'title' => Str::limit($bet['title'], 250),
                        'price' => $bet[$choice['side'] === 'yes' ? 'yes' : 'no'],
                    ]);
                    $mark->save();

                    return response()->json(['bets' => $mark->bets()]);
                }
            }
        }

        abort($bets['status'] === 'unavailable' || $bets['partial'] ? 503 : 422, 'This bet is not open now');
    }

    /**
     * DELETE /analysis/bets — forget one bet (ticker), or all of them, and
     * keep the favorite.
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sport' => ['required', 'string', 'max:64'],
            'espn_id' => ['required', 'string', 'max:32', 'regex:/^\d+$/'],
            'ticker' => ['nullable', 'string', 'max:128'],
        ]);
        $mark = $this->user($request)->gameMarks()
            ->where(['sport' => $data['sport'], 'espn_id' => $data['espn_id']])
            ->first();
        if ($mark === null) {
            return response()->json(['bets' => []]);
        }
        $mark->removeBet($data['ticker'] ?? null);
        $mark->save();

        return response()->json(['bets' => $mark->bets()]);
    }

    /**
     * @return array{sport: string, espn_id: string, day: string, bets: array{status: string, url: ?string, partial: bool, groups: list<array{ticker: string, title: string, bets: list<array{ticker: string, title: string, label: string, team: 'home'|'away'|null, yes: ?float, no: ?float, volume: ?float}>}>}}
     */
    private function read(Request $request): array
    {
        $data = $request->validate([
            'sport' => ['required', 'string', 'max:64'],
            'espn_id' => ['required', 'string', 'max:32', 'regex:/^\d+$/'],
            'day' => ['required', 'date_format:Y-m-d'],
        ]);
        $league = League::find((string) $data['sport']);
        abort_if($league === null, 400, 'Unsupported league');
        $day = Day::parse((string) $data['day']);
        $game = $day === null ? null : $this->center->scheduled($league, $day, (string) $data['espn_id']);
        abort_if($game === null, 404, 'Game not found');

        return [
            'sport' => $league->sport,
            'espn_id' => (string) $data['espn_id'],
            'day' => (string) $data['day'],
            'bets' => $this->bets->forGame($league, $game),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
