<?php

namespace App\Http\Controllers;

use App\Analysis\AnalysisCenter;
use App\Analysis\League;
use App\Analysis\Support\Day;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Analysis Center page and its JSON reads.
 */
class AnalysisCenterController extends Controller
{
    public function __construct(private readonly AnalysisCenter $center) {}

    /**
     * GET /analysis/{category} — the page of one sport (football,
     * basketball, hockey or soccer) with the leagues of that sport.
     */
    public function page(string $category): Response
    {
        $leagues = AnalysisCenter::leagueTabs($category);

        return Inertia::render('analysis/index', [
            'category' => $category,
            'leagues' => $leagues,
            'defaultSport' => $leagues[0]['sport'],
            'today' => Day::today()->format('Y-m-d'),
        ]);
    }

    /**
     * GET /analysis/games?sport=&day= — every game of one league on one day.
     */
    public function games(Request $request): JsonResponse
    {
        [$league, $day] = $this->input($request);
        $out = $this->center->day($league, $day);
        $marked = $this->marks($request, $league);
        $out['games'] = array_map(
            fn (array $g) => $g + ['marked' => isset($marked[$g['espn_id']])],
            $out['games'],
        );

        return response()->json($out);
    }

    /**
     * GET /analysis/games/{espnId}?sport=&day= — the detail of one game.
     */
    public function show(Request $request, string $espnId): JsonResponse
    {
        [$league, $day] = $this->input($request);
        $detail = $this->center->detail($league, $day, $espnId);
        abort_if($detail === null, 404, 'Game not found');

        return response()->json($detail);
    }

    /**
     * @return array{0: League, 1: CarbonImmutable}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'sport' => ['required', 'string', 'max:64'],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $league = League::find((string) $data['sport']);
        abort_if($league === null, 400, 'Unsupported league');
        // The date_format rule already rejects any day Day::parse() cannot read.
        $day = isset($data['day']) ? (Day::parse((string) $data['day']) ?? Day::today()) : Day::today();

        return [$league, $day];
    }

    /**
     * @return array<string, true>
     */
    private function marks(Request $request, League $league): array
    {
        /** @var User $user */
        $user = $request->user();

        $marked = [];
        foreach ($user->gameMarks()->where('sport', $league->sport)->pluck('espn_id') as $id) {
            $marked[(string) $id] = true;
        }

        return $marked;
    }
}
