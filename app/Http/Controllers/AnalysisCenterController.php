<?php

namespace App\Http\Controllers;

use App\Analysis\AnalysisCenter;
use App\Analysis\Export;
use App\Analysis\Favorites;
use App\Analysis\League;
use App\Analysis\Support\Day;
use App\Models\GameMark;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        Favorites::fillDay($league, $day, array_column($out['games'], 'espn_id'));
        $marked = $this->marks($request, $league);
        $out['games'] = array_map(
            fn (array $g) => $g + [
                'marked' => isset($marked[$g['espn_id']]),
                'bets' => ($marked[$g['espn_id']] ?? null)?->bets() ?? [],
            ],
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
     * GET /analysis/favorites — the games any user starred.
     */
    public function favoritesPage(): Response
    {
        return Inertia::render('analysis/favorites', [
            'today' => Day::today()->format('Y-m-d'),
        ]);
    }

    /**
     * GET /analysis/favorites/games?day= — the favorites of every user on one
     * day, with who starred each game.
     */
    public function favoriteGames(Request $request, Favorites $favorites): JsonResponse
    {
        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = isset($data['day']) ? (Day::parse((string) $data['day']) ?? Day::today()) : Day::today();
        /** @var User $user */
        $user = $request->user();

        return response()->json($favorites->day($day, $user));
    }

    /**
     * GET /analysis/export — the one place to download everything as JSON.
     */
    public function exportPage(): Response
    {
        return Inertia::render('analysis/export', [
            'today' => Day::today()->format('Y-m-d'),
        ]);
    }

    /**
     * GET /analysis/export/leagues?day=&category= — the leagues with games on
     * one day, the ones the export page and the league list of a sport offer.
     */
    public function exportLeagues(Request $request): JsonResponse
    {
        $data = $request->validate([
            'day' => ['nullable', 'date_format:Y-m-d'],
            'category' => ['nullable', 'string', Rule::in(AnalysisCenter::CATEGORIES)],
        ]);
        $day = isset($data['day']) ? (Day::parse((string) $data['day']) ?? Day::today()) : Day::today();

        return response()->json($this->center->leaguesOn($day, $data['category'] ?? null));
    }

    /**
     * GET /analysis/export/download?day=&sports[]= — every game of the chosen
     * leagues on one day, with its full detail, its market prices and a
     * glossary, as a JSON file.
     */
    public function exportDownload(Request $request, Export $export): JsonResponse
    {
        $data = $request->validate([
            'day' => ['nullable', 'date_format:Y-m-d'],
            'sports' => ['required', 'array', 'min:1'],
            'sports.*' => ['string', Rule::in(array_keys(League::all()))],
        ]);
        $day = isset($data['day']) ? (Day::parse((string) $data['day']) ?? Day::today()) : Day::today();
        $leagues = array_values(array_map(
            fn (string $sport) => League::get($sport),
            array_unique(array_map('strval', (array) $data['sports'])),
        ));

        /** @var User $user */
        $user = $request->user();
        $marks = [];
        foreach ($user->gameMarks()->get(['sport', 'espn_id']) as $mark) {
            $marks[(string) $mark->sport][(string) $mark->espn_id] = true;
        }

        // A first export reads the box scores of many earlier games from ESPN.
        set_time_limit(300);

        return response()
            ->json($export->build($leagues, $day, $marks), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Content-Disposition', 'attachment; filename="analysis-center-'.$day->format('Y-m-d').'.json"');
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
     * @return array<string, GameMark> by ESPN id
     */
    private function marks(Request $request, League $league): array
    {
        /** @var User $user */
        $user = $request->user();

        $marked = [];
        foreach ($user->gameMarks()->where('sport', $league->sport)->get() as $mark) {
            $marked[$mark->espn_id] = $mark;
        }

        return $marked;
    }
}
