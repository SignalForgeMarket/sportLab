import type { ReactNode } from 'react';
import { letter, num, pct, useT } from './i18n';
import type {
    Game,
    Importance,
    Injury,
    Stakes,
    StakesLevel,
    Team,
    Weather,
} from './types';

export function Condition({ home }: { home: boolean }) {
    const { t } = useT();

    return home ? (
        <span className="inline-flex items-center rounded-md bg-indigo-950/50 px-2 py-0.5 text-xs font-medium text-indigo-300">
            {t('Home')}
        </span>
    ) : (
        <span className="inline-flex items-center rounded-md bg-orange-950/50 px-2 py-0.5 text-xs font-medium text-orange-300">
            {t('Away')}
        </span>
    );
}

export function Rank({ team }: { team: Team }) {
    if (team.elo_rank == null) {
        return <span className="text-slate-500">—</span>;
    }

    const tone =
        team.elo_rank <= 5
            ? 'text-emerald-400'
            : team.rated_teams && team.elo_rank > team.rated_teams - 8
              ? 'text-red-400'
              : 'text-slate-100';

    return (
        <span className={`font-semibold tabular-nums ${tone}`}>
            #{team.elo_rank}
        </span>
    );
}

/**
 * A team's place in the league in attack or defense (#1 is the best): green in
 * the top quarter, red in the bottom quarter.
 */
export function UnitRank({
    rank,
    teams,
    unit,
}: {
    rank: number | null;
    teams: number | null;
    unit: 'offense' | 'defense';
}) {
    const { t } = useT();

    if (rank == null || teams == null) {
        return null;
    }

    const tone =
        rank <= Math.ceil(teams / 4)
            ? 'text-emerald-400'
            : rank > teams - Math.ceil(teams / 4)
              ? 'text-red-400'
              : 'text-slate-400';

    return (
        <span
            title={`${t(unit === 'offense' ? 'Attack' : 'Defense')}: #${rank} ${t('of')} ${teams}`}
            className={`text-[11px] font-medium tabular-nums ${tone}`}
        >
            #{rank}
        </span>
    );
}

// How much the game matters to each team (app/Analysis/Stakes): from the
// standings, the chance to reach the line (or stay out of a bottom zone) if
// the team wins today against if it loses.
export const STAKES_TONE: Record<StakesLevel, string> = {
    high: 'bg-red-950/50 text-red-300',
    medium: 'bg-amber-950/50 text-amber-300',
    low: 'bg-slate-800 text-slate-300',
    none: 'bg-slate-800 text-slate-500 line-through',
};

const STAKES_ORDER: Record<StakesLevel, number> = {
    high: 3,
    medium: 2,
    low: 1,
    none: 0,
};

const STAKES_LABEL: Record<StakesLevel, string> = {
    high: 'High stakes',
    medium: 'Medium stakes',
    low: 'Low stakes',
    none: 'Nothing at stake',
};

const STAKES_REASON: Record<string, string> = {
    postseason: 'Postseason game',
    eliminated: 'Eliminated',
    out_of_race: 'Out of the race',
    clinched: 'Already in the postseason',
    conference_title: 'Playing for the conference title',
    bowl_eligible: 'Already bowl eligible',
    race: 'In the race',
    early_season: 'Early in the season',
    long_shot: 'Long shot',
    safe: 'Almost sure to qualify',
    non_conference: 'Non-conference game',
    no_top_seed: 'Out of the top-4 conference seeds',
    top_seed: 'Top-4 conference seed secured',
    independent: 'Independent team',
    title_race: 'In the title race',
    qualification_race: 'In the race for a qualification place',
    relegation_fight: 'Fighting to avoid relegation',
    nothing_to_play: 'Nothing left to play for',
};

export function stakesLabel(level: StakesLevel, t: (s: string) => string) {
    return t(STAKES_LABEL[level]);
}

export function stakesReason(reason: string, t: (s: string) => string) {
    return STAKES_REASON[reason] ? t(STAKES_REASON[reason]) : reason;
}

export function StakesBadge({ stakes }: { stakes: Stakes | null }) {
    const { t } = useT();

    if (!stakes) {
        return <span className="text-slate-500">—</span>;
    }

    return (
        <div className="min-w-0">
            <span
                className={`rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${STAKES_TONE[stakes.level]}`}
            >
                {stakesLabel(stakes.level, t)}
            </span>
            <div className="mt-0.5 truncate text-[11px] text-slate-500">
                {stakesReason(stakes.reason, t)}
            </div>
        </div>
    );
}

/** The team that needs the game two or more levels more than its opponent. */
export function unevenStakes(game: Game): Team | null {
    const a = game.away.stakes;
    const h = game.home.stakes;

    if (!a || !h) {
        return null;
    }

    const gap = STAKES_ORDER[a.level] - STAKES_ORDER[h.level];

    if (Math.abs(gap) < 2) {
        return null;
    }

    return gap > 0 ? game.away : game.home;
}

function stakesLine(stakes: Stakes, t: (s: string) => string): string {
    if (stakes.kind === 'table') {
        if (stakes.zone === 'title') {
            return t('Chance to win the league');
        }

        const label = stakes.zone_label ?? '';

        return stakes.zone === 'bottom'
            ? `${t('Chance to stay out of:')} ${label}`
            : `${t('Chance to finish in:')} ${label}`;
    }

    if (stakes.kind === 'bowl') {
        return t('Chance of bowl eligibility');
    }

    if (stakes.kind === 'conference') {
        return t('Chance of a top-4 conference seed');
    }

    if (stakes.line === 10) {
        return t('Chance of the top 10 (play-in)');
    }

    return t('Playoff chance');
}

export function StakesBar({ stakes }: { stakes: Stakes }) {
    const { t } = useT();
    const loss = stakes.chance_if_loss;
    const win = stakes.chance_if_win;

    if (loss == null || win == null) {
        return null;
    }

    const now = stakes.chance ?? (loss + win) / 2;

    return (
        <div className="mt-2">
            <div className="mb-1 text-[11px] text-slate-400">
                {stakesLine(stakes, t)}
            </div>
            <div className="relative h-3 rounded-full bg-slate-800">
                <div
                    className="absolute top-0 h-3 rounded-full bg-gradient-to-r from-red-500/70 to-emerald-500/70"
                    style={{
                        left: `${loss * 100}%`,
                        width: `${Math.max(1, (win - loss) * 100)}%`,
                    }}
                />
                <div
                    className="absolute -top-0.5 h-4 w-0.5 bg-slate-100"
                    style={{ left: `${now * 100}%` }}
                />
            </div>
            <div className="mt-1 flex justify-between text-[11px] tabular-nums">
                <span className="text-red-300">
                    {t('If it loses')} {pct(loss)}
                </span>
                <span className="text-slate-300">
                    {t('Now')} {pct(now)}
                </span>
                <span className="text-emerald-300">
                    {t('If it wins')} {pct(win)}
                </span>
            </div>
            <div className="mt-1 text-[11px] text-slate-400">
                {t('This game moves the chance by')}{' '}
                <span className="font-semibold text-slate-100">
                    {Math.round((win - loss) * 100)}%
                </span>
            </div>
        </div>
    );
}

export function streakLength(team: Team): number {
    return team.streak ? Number(team.streak.slice(1)) || 0 : 0;
}

export function Streak({ team }: { team: Team }) {
    const { language } = useT();

    if (!team.streak) {
        return <span className="text-slate-500">—</span>;
    }

    const tone = team.streak.startsWith('W')
        ? 'bg-emerald-950/50 text-emerald-300'
        : team.streak.startsWith('L')
          ? 'bg-red-950/50 text-red-300'
          : 'bg-slate-800 text-slate-300';

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-semibold ${tone}`}
        >
            {letter(team.streak[0], language)}
            {team.streak.slice(1)}
        </span>
    );
}

export function LastFive({ team }: { team: Team }) {
    const { language } = useT();

    if (team.last_five.length === 0) {
        return <span className="text-slate-500">—</span>;
    }

    return (
        <span className="inline-flex gap-0.5">
            {team.last_five.map((result, index) => (
                <span
                    key={index}
                    title={letter(result, language)}
                    className={`inline-block h-3 w-3 rounded-sm ${
                        result === 'W'
                            ? 'bg-emerald-500'
                            : result === 'L'
                              ? 'bg-red-500'
                              : 'bg-slate-500'
                    }`}
                />
            ))}
        </span>
    );
}

export const IMPORTANCE_TONE: Record<string, string> = {
    high: 'bg-red-950/50 text-red-300',
    medium: 'bg-amber-950/50 text-amber-300',
    low: 'bg-slate-800 text-slate-400',
};

export function ImportanceBadge({ value }: { value: Importance }) {
    const { t } = useT();

    if (!value) {
        return (
            <span className="rounded-md bg-slate-800 px-2 py-0.5 text-xs text-slate-400">
                {t('No depth chart')}
            </span>
        );
    }

    const label =
        value === 'high'
            ? 'High importance'
            : value === 'medium'
              ? 'Medium importance'
              : 'Low importance';

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs whitespace-nowrap ${IMPORTANCE_TONE[value]}`}
        >
            {t(label)}
        </span>
    );
}

const STATUS_LABEL: Record<string, string> = {
    out: 'Out',
    ir: 'Injured reserve',
    doubtful: 'Doubtful',
    questionable: 'Questionable',
};

export function StatusBadge({ injury }: { injury: Injury }) {
    const { t } = useT();
    const tone =
        injury.status_kind === 'out' || injury.status_kind === 'ir'
            ? 'bg-red-950/50 text-red-300'
            : injury.status_kind === 'doubtful' ||
                injury.status_kind === 'questionable'
              ? 'bg-amber-950/50 text-amber-300'
              : 'bg-slate-800 text-slate-300';
    const label = STATUS_LABEL[injury.status_kind]
        ? t(STATUS_LABEL[injury.status_kind])
        : t(injury.status) || '—';

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs whitespace-nowrap ${tone}`}
        >
            {label}
        </span>
    );
}

export function TopInjury({ team }: { team: Team }) {
    const injury = team.top_injury;

    if (!injury) {
        return <span className="text-slate-500">—</span>;
    }

    const tone = injury.importance
        ? IMPORTANCE_TONE[injury.importance]
        : 'bg-slate-800 text-slate-400';

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs whitespace-nowrap ${tone}`}
            title={`${injury.name} · ${injury.status}`}
        >
            {injury.position || '?'}
            {team.injury_count > 1 ? ` +${team.injury_count - 1}` : ''}
        </span>
    );
}

export function Rest({ days }: { days: number | null }) {
    const { t } = useT();

    if (days == null) {
        return <span className="text-slate-500">—</span>;
    }

    return (
        <span className="text-slate-200 tabular-nums">
            {days} {t('d')}
        </span>
    );
}

export const WEATHER_TONE: Record<string, string> = {
    high: 'bg-red-950/50 text-red-300',
    medium: 'bg-amber-950/50 text-amber-300',
    low: 'bg-emerald-950/50 text-emerald-300',
};

export function WeatherChip({ weather }: { weather: Weather | null }) {
    const { t } = useT();

    if (!weather) {
        return null;
    }

    if (weather.indoor) {
        return (
            <span className="rounded-md bg-slate-800 px-2 py-0.5 text-slate-300">
                🏟 {t('Indoor')}
            </span>
        );
    }

    if (!weather.impact) {
        return null;
    }

    return (
        <span
            className={`rounded-md px-2 py-0.5 tabular-nums ${WEATHER_TONE[weather.impact]}`}
        >
            {weather.temperature_f != null ? `${weather.temperature_f}°F` : ''}
            {weather.gust_mph != null ? ` · 💨 ${weather.gust_mph} mph` : ''}
            {weather.precipitation_pct != null
                ? ` · 🌧 ${weather.precipitation_pct}%`
                : ''}
        </span>
    );
}

export function Role({ injury }: { injury: Injury }) {
    const { t } = useT();

    if (!injury.role) {
        return null;
    }

    const label =
        injury.role === 'starter'
            ? 'Starter'
            : injury.role === 'backup'
              ? 'Backup'
              : injury.role === 'depth'
                ? 'Low on the depth chart'
                : 'Not on the depth chart';

    return (
        <span className="text-xs text-slate-500">
            {t(label)}
            {injury.depth_position ? ` · ${injury.depth_position}` : ''}
            {injury.depth ? ` (${injury.depth})` : ''}
        </span>
    );
}

export function Card({
    title,
    children,
}: {
    title: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
            <h3 className="mb-3 text-xs font-semibold tracking-wide text-slate-400 uppercase">
                {title}
            </h3>
            {children}
        </section>
    );
}

// Every column grows with the screen, so a wide screen spreads the numbers out
// instead of leaving the space to the team name alone.
export const COLS =
    'grid grid-cols-[minmax(76px,0.9fr)_minmax(150px,2fr)_minmax(118px,1.1fr)_minmax(58px,0.8fr)_minmax(52px,0.8fr)_minmax(72px,1fr)_minmax(44px,0.7fr)_minmax(84px,1fr)_minmax(42px,0.7fr)_minmax(42px,0.7fr)_minmax(48px,0.7fr)_minmax(56px,0.9fr)_minmax(64px,0.8fr)] items-center gap-3';

/** Green for the better of two numbers; with low, the smaller one is better. */
export function betterTone(
    a: number | null,
    b: number | null,
    low = false,
): string {
    return a != null && b != null && (low ? a < b : a > b)
        ? 'text-emerald-400 font-semibold'
        : 'text-slate-200';
}

/** Points for minus points against, per game. */
export function pointsDiff(team: Team): { text: string; tone: string } {
    if (team.points_for == null || team.points_against == null) {
        return { text: '—', tone: 'text-slate-500' };
    }

    const diff = team.points_for - team.points_against;

    return {
        text: `${diff > 0 ? '+' : ''}${diff.toFixed(1)}`,
        tone: diff >= 0 ? 'text-emerald-400' : 'text-red-400',
    };
}

export function TeamRow({ team, opponent }: { team: Team; opponent: Team }) {
    const { t } = useT();
    const diff = pointsDiff(team);

    return (
        <div className={`${COLS} px-4 py-2 text-sm`}>
            <div>
                <Condition home={team.home} />
            </div>
            <div className="min-w-0">
                <div className="truncate font-semibold text-slate-100">
                    {team.name}
                </div>
                <div className="text-xs text-slate-500">{team.abbr}</div>
            </div>
            <div>
                <StakesBadge stakes={team.stakes} />
            </div>
            <div>
                <Rank team={team} />
            </div>
            <div className="text-slate-200 tabular-nums">
                {team.record || '—'}
            </div>
            <div className="text-slate-200 tabular-nums">
                {team.condition_record || '—'}{' '}
                <span className="text-xs text-slate-500">
                    {t(team.home ? 'home' : 'road')}
                </span>
            </div>
            <div>
                <Streak team={team} />
            </div>
            <div>
                <LastFive team={team} />
            </div>
            <div
                className={`tabular-nums ${betterTone(team.points_for, opponent.points_for)}`}
            >
                {num(team.points_for)}
                <div>
                    <UnitRank
                        rank={team.offense_rank}
                        teams={team.unit_teams}
                        unit="offense"
                    />
                </div>
            </div>
            <div
                className={`tabular-nums ${betterTone(team.points_against, opponent.points_against, true)}`}
            >
                {num(team.points_against)}
                <div>
                    <UnitRank
                        rank={team.defense_rank}
                        teams={team.unit_teams}
                        unit="defense"
                    />
                </div>
            </div>
            <div className={`tabular-nums ${diff.tone}`}>{diff.text}</div>
            <div>
                <TopInjury team={team} />
            </div>
            <div>
                <Rest days={team.rest_days} />
            </div>
        </div>
    );
}
