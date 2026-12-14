<?php

namespace App\Http\Controllers;

use App\Analysis\League;
use App\Models\GameMark;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Add a game to the favorites, or remove it. Each user adds and removes only
 * their own star; the Favorites page shows the stars of every user.
 */
class GameMarkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        [$user, $sport, $espnId] = $this->input($request);
        $day = (string) $request->validate(['day' => ['required', 'date_format:Y-m-d']])['day'];
        GameMark::query()->updateOrCreate(
            ['user_id' => $user->id, 'sport' => $sport, 'espn_id' => $espnId],
            ['day' => $day],
        );

        return response()->json(['marked' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        [$user, $sport, $espnId] = $this->input($request);
        GameMark::query()->where(['user_id' => $user->id, 'sport' => $sport, 'espn_id' => $espnId])->delete();

        return response()->json(['marked' => false]);
    }

    /**
     * @return array{0: User, 1: string, 2: string}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'sport' => ['required', 'string', 'max:64'],
            'espn_id' => ['required', 'string', 'max:32', 'regex:/^\d+$/'],
        ]);
        abort_if(League::find((string) $data['sport']) === null, 400, 'Unsupported league');
        /** @var User $user */
        $user = $request->user();

        return [$user, (string) $data['sport'], (string) $data['espn_id']];
    }
}
