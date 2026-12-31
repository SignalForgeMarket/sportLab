// The JSON shapes of GET /analysis/games and GET /analysis/games/{espnId}
// (app/Analysis/AnalysisCenter.php).

export type Importance = 'high' | 'medium' | 'low' | null;

export type Injury = {
    name: string;
    position: string;
    status: string;
    status_kind: 'out' | 'ir' | 'doubtful' | 'questionable' | 'other';
    importance: Importance;
    role: 'starter' | 'backup' | 'depth' | 'not_listed' | null;
    depth_position: string | null;
    depth: number | null;
    athlete_id: string;
    position_name: string;
    report_date: string | null;
    return_date: string | null;
    injury_type: string | null;
    tracked: boolean | null;
    last_played: string | null;
    games_missed: number | null;
    record_without: string | null;
    starts: number | null;
};

export type Weather = {
    indoor: boolean;
    temperature_f: number | null;
    gust_mph: number | null;
    precipitation_pct: number | null;
    impact: 'high' | 'medium' | 'low' | null;
};

export type StakesLevel = 'high' | 'medium' | 'low' | 'none';

export type Stakes = {
    level: StakesLevel;
    reason: string;
    kind: 'seeds' | 'bowl' | 'conference' | 'table';
    line: number;
    group: string | null;
    seed: number | null;
    games_left: number | null;
    chance: number | null;
    chance_if_win: number | null;
    chance_if_loss: number | null;
    zone?: 'title' | 'top' | 'bottom' | null;
    zone_label?: string | null;
};

export type Team = {
    id: string;
    abbr: string;
    name: string;
    home: boolean;
    elo_rank: number | null;
    rated_teams: number | null;
    record: string;
    condition_record: string;
    streak: string | null;
    last_five: string[];
    points_for: number | null;
    points_against: number | null;
    offense_rank: number | null;
    defense_rank: number | null;
    unit_teams: number | null;
    rest_days: number | null;
    last_game: string | null;
    top_injury: Injury | null;
    injury_count: number;
    stakes: Stakes | null;
    lineup_published: boolean | null;
};

export type BetSide = 'yes' | 'no';

/** The Kalshi bet a user chose for a favorite (GameMark::bet). */
export type ChosenBet = {
    ticker: string;
    side: BetSide | null;
    group: string | null;
    title: string | null;
    /** Cents when it was chosen. */
    price: number | null;
    url: string;
};

/** One open Kalshi market; yes and no are prices in cents, null = no offer. */
export type Bet = {
    ticker: string;
    title: string;
    label: string;
    team: 'home' | 'away' | null;
    yes: number | null;
    no: number | null;
};

export type BetGroup = { ticker: string; title: string; bets: Bet[] };

/** GET /analysis/bets (app/Analysis/Kalshi/GameBets.php). */
export type GameBets = {
    status: 'ok' | 'not_listed' | 'unsupported' | 'unavailable';
    url: string | null;
    partial: boolean;
    groups: BetGroup[];
};

export type Fan = { id: number; name: string; bet: ChosenBet | null };

export type Game = {
    espn_id: string;
    start_time: string | null;
    venue: string | null;
    broadcast: string | null;
    state: string;
    neutral: boolean;
    weather: Weather | null;
    marked?: boolean;
    /** The bet the signed-in user chose for this favorite. */
    bet?: ChosenBet | null;
    /** Only on the Favorites page: every user who starred the game. */
    favorited_by?: Fan[];
    away: Team;
    home: Team;
};

export type Day = {
    sport: string;
    league: string;
    category: string;
    periods: number;
    date: string;
    season_year: number | null;
    season_type: number | null;
    week: number | null;
    games: Game[];
};

/** GET /analysis/favorites/games (app/Analysis/Favorites.php). */
export type FavoritesDay = {
    date: string;
    days: { day: string; games: number }[];
    leagues: Day[];
    unavailable: number;
};

export type PeriodLine = {
    games: number;
    quarters_for: number[];
    quarters_against: number[];
    first_half_for: number | null;
    first_half_against: number | null;
    second_half_for: number | null;
    second_half_against: number | null;
    game_for: number | null;
    game_against: number | null;
};

export type Scoring = {
    season: PeriodLine;
    last_ten: PeriodLine;
    last_five: PeriodLine;
    condition: PeriodLine;
};

export type Meeting = {
    date: string;
    home_abbr: string;
    away_abbr: string;
    home_score: number;
    away_score: number;
    winner_abbr: string | null;
};

export type RecentGame = {
    date: string;
    home: boolean;
    opponent_abbr: string;
    own: number;
    opp: number;
    result: string;
};

export type Regular = {
    athlete_id: string;
    name: string;
    position: string;
    position_name: string;
    starts: number;
    games: number;
};

export type Detail = {
    sport: string;
    periods: number;
    game: Game;
    away_scoring: Scoring;
    home_scoring: Scoring;
    away_injuries: Injury[];
    home_injuries: Injury[];
    head_to_head: {
        away_wins: number;
        home_wins: number;
        ties: number;
        seasons: number;
        meetings: Meeting[];
    };
    away_recent: RecentGame[];
    home_recent: RecentGame[];
    away_regulars: Regular[] | null;
    home_regulars: Regular[] | null;
};

export type LeagueTab = {
    sport: string;
    label: string;
    category: string;
};

/** GET /analysis/export/leagues: the leagues with games on one day, and the ones ESPN did not answer for. */
export type DayLeagues = {
    leagues: (LeagueTab & { games: number })[];
    failed: string[];
};
