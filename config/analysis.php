<?php

/*
|--------------------------------------------------------------------------
| Analysis Center
|--------------------------------------------------------------------------
|
| Every league the Analysis Center reads. Each league has a "family" that
| decides how its history is read and how its Elo moves:
|
| - football: one ESPN scoreboard per week (regular season + postseason),
|   FiveThirtyEight-style Elo, three seasons of history.
| - daily: one ESPN scoreboard per day (NBA, NHL, men's college basketball),
|   two seasons of history.
| - soccer: one ESPN scoreboard per month, Elo with draws, two seasons.
|
| "periods" is the number of regulation periods shown in the detail view
| (quarters, three hockey periods, or two halves).
|
*/

$soccer = fn (string $label, array $extra = []) => array_merge([
    'label' => $label,
    'family' => 'soccer',
    'periods' => 2,
    'depth_chart' => false,
    'indoor_sport' => false,
    'history_seasons' => 2,
    // Month the season starts: 7 = a European August-May season, 1 = a
    // calendar-year season (the Americas, Scandinavia, Asia).
    'season_start_month' => 7,
    // Regular-season games per team. Null = a double round robin, 2 x (teams - 1).
    'season_games' => null,
    'elo' => ['k' => 20.0, 'home' => 65.0, 'carry' => 0.8],
    'stakes' => 'table',
], $extra);

return [

    'espn' => [
        'site' => env('ESPN_SITE_BASE', 'https://site.api.espn.com/apis/site/v2/sports'),
        // A second edge for the same backend. ESPN sometimes answers 403 on the
        // primary host for scripted clients; the fallback host serves the same JSON.
        'site_fallback' => env('ESPN_SITE_FALLBACK', 'https://site.web.api.espn.com/apis/site/v2/sports'),
        'standings' => env('ESPN_STANDINGS_BASE', 'https://site.api.espn.com/apis/v2/sports'),
        'timeout' => (int) env('ESPN_TIMEOUT', 15),
        'concurrency' => (int) env('ESPN_CONCURRENCY', 8),
    ],

    'timezone' => 'America/New_York',

    // Cache lifetimes, in seconds.
    'ttl' => [
        'scoreboard' => 120,
        'summary' => 15 * 60,
        'depth_chart' => 6 * 3600,
        'standings' => 10 * 60,
        'stakes' => 10 * 60,
    ],

    'leagues' => [
        'football/nfl' => [
            'label' => 'NFL',
            'family' => 'football',
            'periods' => 4,
            'depth_chart' => true,
            'indoor_sport' => false,
            'history_seasons' => 3,
            'regular_weeks' => 18,
            'postseason_weeks' => 5,
            'groups' => null,
            'elo' => ['k' => 20.0, 'home' => 48.0, 'carry' => 2 / 3],
            'stakes' => 'nfl',
        ],
        'football/college-football' => [
            'label' => 'NCAAF',
            'family' => 'football',
            'periods' => 4,
            'depth_chart' => false,
            'indoor_sport' => false,
            'history_seasons' => 3,
            'regular_weeks' => 16,
            'postseason_weeks' => 1,
            'groups' => '80',
            'elo' => ['k' => 25.0, 'home' => 55.0, 'carry' => 0.5],
            'stakes' => 'bowl',
        ],
        'basketball/nba' => [
            'label' => 'NBA',
            'family' => 'daily',
            'periods' => 4,
            'depth_chart' => true,
            'indoor_sport' => true,
            'history_seasons' => 2,
            'query' => 'limit=100',
            'season_open' => [10, 20],
            'season_close' => [6, 25],
            'elo' => ['k' => 20.0, 'home' => 70.0, 'carry' => 0.75, 'hockey' => false, 'min_games' => 0],
            'stakes' => 'nba',
        ],
        'hockey/nhl' => [
            'label' => 'NHL',
            'family' => 'daily',
            'periods' => 3,
            'depth_chart' => false,
            'indoor_sport' => true,
            'history_seasons' => 2,
            'query' => 'limit=100',
            'season_open' => [10, 1],
            'season_close' => [6, 25],
            'elo' => ['k' => 8.0, 'home' => 50.0, 'carry' => 0.7, 'hockey' => true, 'min_games' => 0],
            'stakes' => 'nhl',
        ],
        'basketball/mens-college-basketball' => [
            'label' => 'NCAAB',
            'family' => 'daily',
            'periods' => 2,
            'depth_chart' => false,
            'indoor_sport' => true,
            'history_seasons' => 2,
            // groups=50 is Division I; a full day has more than 100 games.
            'query' => 'groups=50&limit=400',
            'season_open' => [11, 1],
            'season_close' => [4, 10],
            'elo' => ['k' => 20.0, 'home' => 80.0, 'carry' => 0.5, 'hockey' => false, 'min_games' => 4],
            'stakes' => 'ncaab',
        ],

        // Domestic soccer leagues. Cups and international competitions are left
        // out: their teams come from different leagues and they have no table.
        'soccer/eng.1' => $soccer('Premier League'),
        'soccer/eng.2' => $soccer('Championship', ['season_games' => 46]),
        'soccer/eng.3' => $soccer('League One', ['season_games' => 46]),
        'soccer/esp.1' => $soccer('La Liga'),
        'soccer/esp.2' => $soccer('LaLiga 2'),
        'soccer/ger.1' => $soccer('Bundesliga'),
        'soccer/ger.2' => $soccer('2. Bundesliga'),
        'soccer/ita.1' => $soccer('Serie A'),
        'soccer/ita.2' => $soccer('Serie B'),
        'soccer/fra.1' => $soccer('Ligue 1'),
        'soccer/ned.1' => $soccer('Eredivisie'),
        'soccer/por.1' => $soccer('Liga Portugal'),
        'soccer/bel.1' => $soccer('Belgian Pro League', ['season_games' => 30]),
        'soccer/sco.1' => $soccer('Scottish Premiership', ['season_games' => 33]),
        'soccer/sui.1' => $soccer('Swiss Super League', ['season_games' => 33]),
        'soccer/tur.1' => $soccer('Süper Lig'),
        'soccer/gre.1' => $soccer('Super League Greece', ['season_games' => 26]),
        'soccer/cze.1' => $soccer('Czech First League', ['season_games' => 30]),
        'soccer/ksa.1' => $soccer('Saudi Pro League'),
        'soccer/swe.1' => $soccer('Allsvenskan', ['season_start_month' => 1]),
        'soccer/nor.1' => $soccer('Eliteserien', ['season_start_month' => 1]),
        'soccer/usa.1' => $soccer('MLS', ['season_start_month' => 1, 'season_games' => 34]),
        'soccer/usa.nwsl' => $soccer('NWSL', ['season_start_month' => 1, 'season_games' => 26]),
        'soccer/usa.usl.1' => $soccer('USL Championship', ['season_start_month' => 1, 'season_games' => 34]),
        'soccer/mex.1' => $soccer('Liga MX', ['season_games' => 17]),
        'soccer/bra.1' => $soccer('Brasileirão', ['season_start_month' => 1]),
        'soccer/bra.2' => $soccer('Brasileirão Série B', ['season_start_month' => 1]),
        'soccer/arg.1' => $soccer('Liga Profesional', ['season_start_month' => 1, 'season_games' => 16]),
        'soccer/col.1' => $soccer('DIMAYOR', ['season_start_month' => 1, 'season_games' => 19]),
        'soccer/per.1' => $soccer('Liga 1', ['season_start_month' => 1, 'season_games' => 17]),
        'soccer/chi.1' => $soccer('Liga de Primera', ['season_start_month' => 1]),
        'soccer/uru.1' => $soccer('Primera División (URU)', ['season_start_month' => 1, 'season_games' => 15]),
        'soccer/ecu.1' => $soccer('Liga Pro', ['season_start_month' => 1, 'season_games' => 15]),
        'soccer/jpn.1' => $soccer('J1 League', ['season_start_month' => 1]),
        'soccer/chn.1' => $soccer('Chinese Super League', ['season_start_month' => 1]),
    ],

];
