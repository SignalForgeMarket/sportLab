// Analysis Center: an admin reads every game of one league or of
// all the leagues of a sport on one day
// (US Eastern) before deciding which ones to follow. Backed by
// GET /analysis/games and GET /analysis/games/{espnId}
// (app/Http/Controllers/AnalysisCenterController.php). Elo is shown only as
// a rank. Nothing on this page places a bet.

import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { BetsDialog } from '@/components/analysis/bets-dialog';
import { GameDialog } from '@/components/analysis/game-dialog';
import {
    DayPicker,
    GameCard,
    GameTable,
    LanguageSwitch,
    storeDay,
    storedDay,
} from '@/components/analysis/game-list';
import { useT } from '@/components/analysis/i18n';
import { streakLength, unevenStakes } from '@/components/analysis/parts';
import type {
    ChosenBet,
    Day,
    DayLeagues,
    Game,
    LeagueTab,
} from '@/components/analysis/types';
import { HttpError, requestJson } from '@/lib/http';
import { SPORTS } from '@/components/analysis/sports';
import { analysis } from '@/routes';
import { games as gamesRoute } from '@/routes/analysis';
import { leagues as dayLeagues } from '@/routes/analysis/export';
import marksRoute from '@/routes/analysis/marks';

type SortKey = 'time' | 'league' | 'rank_gap' | 'streak' | 'rest';
type FilterKey = 'all' | 'marked' | 'injuries' | 'uneven';

const CATEGORY_LABEL: Record<string, string> = Object.fromEntries(
    SPORTS.map((item) => [item.category, item.title]),
);

// The page opens with the games of every league of the sport, and offers only
// the leagues with games on the day: as buttons, or as a list from this many on.
const MAX_LEAGUE_BUTTONS = 6;

const ALL = 'all';

// Leagues read at the same time.
const LOADERS = 3;

// One game of the list, with its league.
type Row = { key: string; sport: string; league: string; game: Game };

type Props = {
    category: string;
    leagues: LeagueTab[];
    today: string;
};

// Each sport is its own page. A new key gives a fresh state when the side
// menu moves from one sport to another (Inertia keeps the same component).
export default function AnalysisCenter(props: Props) {
    return <SportPage key={props.category} {...props} />;
}

function SportPage({ category, leagues, today }: Props) {
    const { t } = useT();
    const many = leagues.length > MAX_LEAGUE_BUTTONS;
    const [sport, setSport] = useState(ALL);
    const [day, setDay] = useState(() => storedDay() ?? today);
    // The leagues read so far, by sport.
    const [days, setDays] = useState<Record<string, Day>>({});
    const [found, setFound] = useState<DayLeagues | null>(null);
    const [failed, setFailed] = useState<string[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [betting, setBetting] = useState<string | null>(null);
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<SortKey>('time');
    const [filter, setFilter] = useState<FilterKey>('all');

    const soccer = category === 'soccer';
    const sportTitle = t(CATEGORY_LABEL[category] ?? category);

    useEffect(() => {
        let live = true;
        const load = async (key: string) => {
            const body = await requestJson<Day>(
                gamesRoute.url({ query: { sport: key, day } }),
            );

            if (live) {
                setDays((now) => ({ ...now, [key]: body }));
            }
        };
        const loadAll = async () => {
            const body = await requestJson<DayLeagues>(
                dayLeagues.url({ query: { day, category } }),
            );

            if (!live) {
                return;
            }

            setFound(body);
            setFailed(body.failed);
            const queue = [...body.leagues];
            const work = async () => {
                for (
                    let next = queue.shift();
                    live && next;
                    next = queue.shift()
                ) {
                    const { sport: key, label } = next;

                    try {
                        await load(key);
                    } catch {
                        if (live) {
                            setFailed((now) => [...now, label]);
                        }
                    }
                }
            };
            await Promise.all(Array.from({ length: LOADERS }, work));
        };

        loadAll().catch((caught: unknown) => {
            if (live) {
                setError(
                    caught instanceof HttpError && caught.status === 403
                        ? 'Admin role required.'
                        : 'Failed to load the games.',
                );
            }
        });

        return () => {
            live = false;
        };
    }, [category, day]);

    const closePanel = useCallback(() => setSelected(null), []);
    const closeBets = useCallback(() => setBetting(null), []);

    const update = (row: Row, change: Partial<Game>) =>
        setDays((now) => {
            const league = now[row.sport];

            return league
                ? {
                      ...now,
                      [row.sport]: {
                          ...league,
                          games: league.games.map((g) =>
                              g.espn_id === row.game.espn_id
                                  ? { ...g, ...change }
                                  : g,
                          ),
                      },
                  }
                : now;
        });

    const reset = () => {
        setDays({});
        setFound(null);
        setFailed([]);
        setError(null);
        closePanel();
        closeBets();
    };

    const pickDay = (next: string) => {
        if (next && next !== day) {
            storeDay(next);
            setDay(next);
            // Another day has other leagues.
            setSport(ALL);
            reset();
        }
    };

    const toggleMark = (row: Row) => {
        const { game } = row;
        const marked = game.marked === true;
        const mark = { sport: row.sport, espn_id: game.espn_id };
        setError(null);

        // A favorite is a game the user is going to bet on: choose the bet now.
        if (!marked && game.state !== 'post') {
            setBetting(row.key);
        }

        // The bet goes away with the star.
        update(row, { marked: !marked, bet: null });
        requestJson(
            marked ? marksRoute.destroy.url() : marksRoute.store.url(),
            marked ? 'delete' : 'post',
            marked ? mark : { ...mark, day },
        ).catch(() => {
            update(row, { marked, bet: game.bet ?? null });

            if (!marked) {
                closeBets();
            }

            setError('Failed to save the favorite.');
        });
    };

    // Every game read, in the order of the leagues.
    const all = useMemo<Row[]>(
        () =>
            leagues.flatMap((l) =>
                (days[l.sport]?.games ?? []).map((game) => ({
                    key: `${l.sport}:${game.espn_id}`,
                    sport: l.sport,
                    league: l.label,
                    game,
                })),
            ),
        [days, leagues],
    );
    const bettingRow = all.find((row) => row.key === betting);
    const selectedRow = all.find((row) => row.key === selected);
    const mixed = sport === ALL;
    const offered = found?.leagues ?? [];
    const single = offered.length === 1;
    const total = offered.reduce((sum, l) => sum + l.games, 0);
    const pending =
        found === null ||
        found.leagues.some(
            (l) =>
                (mixed || l.sport === sport) &&
                !days[l.sport] &&
                !failed.includes(l.label),
        );
    const shown = mixed ? all : all.filter((row) => row.sport === sport);

    const games = useMemo(() => {
        let rows =
            sport === ALL ? all : all.filter((row) => row.sport === sport);
        const needle = search.trim().toLowerCase();

        if (needle) {
            rows = rows.filter(({ game: g }) =>
                [g.away.name, g.away.abbr, g.home.name, g.home.abbr].some(
                    (text) => text.toLowerCase().includes(needle),
                ),
            );
        }

        if (filter === 'marked') {
            rows = rows.filter(({ game: g }) => g.marked === true);
        }

        if (filter === 'injuries') {
            rows = rows.filter(
                ({ game: g }) =>
                    g.away.top_injury?.importance === 'high' ||
                    g.home.top_injury?.importance === 'high',
            );
        }

        if (filter === 'uneven') {
            rows = rows.filter(({ game: g }) => unevenStakes(g) != null);
        }

        const sorted = [...rows];
        const gap = (g: Game) =>
            g.away.elo_rank != null && g.home.elo_rank != null
                ? Math.abs(g.away.elo_rank - g.home.elo_rank)
                : -1;

        // One league comes sorted from ESPN; several have to be mixed.
        if (sort === 'time' && sport === ALL) {
            sorted.sort((a, b) =>
                (a.game.start_time ?? '~').localeCompare(
                    b.game.start_time ?? '~',
                ),
            );
        }

        if (sort === 'rank_gap') {
            sorted.sort((a, b) => gap(b.game) - gap(a.game));
        }

        if (sort === 'streak') {
            sorted.sort(
                ({ game: a }, { game: b }) =>
                    Math.max(streakLength(b.away), streakLength(b.home)) -
                    Math.max(streakLength(a.away), streakLength(a.home)),
            );
        }

        if (sort === 'rest') {
            sorted.sort(
                ({ game: a }, { game: b }) =>
                    Math.max(b.away.rest_days ?? 0, b.home.rest_days ?? 0) -
                    Math.max(a.away.rest_days ?? 0, a.home.rest_days ?? 0),
            );
        }

        return sorted;
    }, [all, sport, search, filter, sort]);

    const chip = (active: boolean) =>
        `rounded-lg border px-3 py-1.5 text-sm ${
            active
                ? 'border-emerald-500 bg-emerald-600 font-semibold text-white'
                : 'border-slate-700 text-slate-300'
        }`;
    const control =
        'rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-100';

    return (
        <>
            <Head title={`${sportTitle} · ${t('Analysis Center')}`} />
            <div className="analysis-center flex min-w-0 flex-col gap-4 p-4 text-slate-100 sm:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-100">
                            {sportTitle}
                        </h1>
                        <p className="mt-1 text-sm text-slate-400">
                            {t(
                                'Read the games of one day before you decide. Nothing is bet from here.',
                            )}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-sm text-slate-300">
                        <DayPicker day={day} today={today} onPick={pickDay} />
                        <LanguageSwitch />
                    </div>
                </div>

                {many ? (
                    <select
                        aria-label={t('League')}
                        value={sport}
                        onChange={(event) => setSport(event.target.value)}
                        className={`${control} max-w-sm`}
                    >
                        <option value={ALL}>
                            {t('All leagues')}
                            {found ? ` (${total})` : ''}
                        </option>
                        {offered.map((l) => (
                            <option key={l.sport} value={l.sport}>
                                {l.label} ({l.games})
                            </option>
                        ))}
                    </select>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {offered.length > 0 && !single ? (
                            <button
                                type="button"
                                aria-pressed={mixed}
                                onClick={() => setSport(ALL)}
                                className={chip(mixed)}
                            >
                                {t('All leagues')} ({total})
                            </button>
                        ) : null}
                        {offered.map((l) => (
                            <button
                                key={l.sport}
                                type="button"
                                aria-pressed={single || sport === l.sport}
                                onClick={() => setSport(l.sport)}
                                className={chip(single || sport === l.sport)}
                            >
                                {l.label} ({l.games})
                            </button>
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder={t('Search team')}
                        aria-label={t('Search team')}
                        className={`${control} min-w-48 flex-1`}
                    />
                    <select
                        value={sort}
                        onChange={(event) =>
                            setSort(event.target.value as SortKey)
                        }
                        className={control}
                    >
                        <option value="time">{t('Sort: kickoff time')}</option>
                        {mixed && !single ? (
                            <option value="league">
                                {t('Sort: by league')}
                            </option>
                        ) : null}
                        <option value="rank_gap">
                            {t('Largest Elo rank gap')}
                        </option>
                        <option value="streak">{t('Longest streak')}</option>
                        <option value="rest">{t('Most days of rest')}</option>
                    </select>
                    <select
                        value={filter}
                        onChange={(event) =>
                            setFilter(event.target.value as FilterKey)
                        }
                        className={control}
                    >
                        <option value="all">{t('All games')}</option>
                        <option value="marked">{t('My favorites')}</option>
                        <option value="injuries">
                            {t(
                                soccer
                                    ? 'With a missing regular'
                                    : 'With a high-importance injury',
                            )}
                        </option>
                        <option value="uneven">{t('Uneven stakes')}</option>
                    </select>
                </div>

                {error ? (
                    <div className="rounded-xl border border-red-900/40 bg-red-950/30 p-4 text-sm text-red-300">
                        {t(error)}
                    </div>
                ) : null}
                {pending && !error ? (
                    <p className="text-sm text-slate-400">
                        {t('Loading the games.')}
                    </p>
                ) : null}
                {!pending &&
                !error &&
                shown.length === 0 &&
                failed.length === 0 ? (
                    <p className="text-sm text-slate-400">
                        {t('No games on this day.')}
                    </p>
                ) : null}
                {!pending && shown.length > 0 && games.length === 0 ? (
                    <p className="text-sm text-slate-400">
                        {t('No games match the filters.')}
                    </p>
                ) : null}

                {failed.length > 0 ? (
                    <p className="text-sm text-amber-300">
                        {t('Could not be read:')} {failed.join(', ')}.
                    </p>
                ) : null}

                {games.length > 0 ? (
                    <GameTable soccer={soccer}>
                        {games.map((row) => (
                            <GameCard
                                key={row.key}
                                game={row.game}
                                league={
                                    mixed && !single ? row.league : undefined
                                }
                                selected={selected === row.key}
                                marked={row.game.marked === true}
                                onAnalyze={() => setSelected(row.key)}
                                onToggle={() => toggleMark(row)}
                                onBets={() => setBetting(row.key)}
                            />
                        ))}
                    </GameTable>
                ) : null}
                <p className="text-xs text-slate-500">
                    {t(
                        soccer
                            ? 'Elo rank: the team’s place in our Elo model for this league (1 is the best). GF and GA: average goals for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Absences: regular starters missing from the published lineup. Last 5: the newest game is on the left.'
                            : 'Elo rank: the team’s place in our Elo model (1 is the best). PF and PA: average points for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Rest: days since the last game. Last 5: the newest game is on the left.',
                    )}
                </p>

                {bettingRow ? (
                    <BetsDialog
                        key={`bets:${bettingRow.key}`}
                        sport={bettingRow.sport}
                        day={day}
                        game={bettingRow.game}
                        chosen={bettingRow.game.bet ?? null}
                        onChange={(bet: ChosenBet | null) =>
                            update(bettingRow, { bet })
                        }
                        onClose={closeBets}
                    />
                ) : null}
                {selectedRow ? (
                    <GameDialog
                        key={selectedRow.key}
                        sport={selectedRow.sport}
                        category={category}
                        day={day}
                        espnId={selectedRow.game.espn_id}
                        onClose={closePanel}
                    />
                ) : null}
            </div>
        </>
    );
}

AnalysisCenter.layout = {
    breadcrumbs: [
        {
            title: 'Analysis Center',
            href: analysis(),
        },
    ],
};
