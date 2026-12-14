// Analysis Center: an admin reads every game of one league on one day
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
    Game,
    LeagueTab,
} from '@/components/analysis/types';
import { HttpError, requestJson } from '@/lib/http';
import { SPORTS } from '@/components/analysis/sports';
import { analysis } from '@/routes';
import { games as gamesRoute } from '@/routes/analysis';
import marksRoute from '@/routes/analysis/marks';

type SortKey = 'time' | 'rank_gap' | 'streak' | 'rest';
type FilterKey = 'all' | 'marked' | 'injuries' | 'uneven';

const CATEGORY_LABEL: Record<string, string> = Object.fromEntries(
    SPORTS.map((item) => [item.category, item.title]),
);

// The last league picked in each sport (local storage).
const leagueKey = (category: string) => `analysis_league_${category}`;

function storedLeague(category: string, leagues: LeagueTab[]): string | null {
    const value = window.localStorage.getItem(leagueKey(category));

    return leagues.some((l) => l.sport === value) ? value : null;
}

// A category with more leagues than this picks its league from a list.
const MAX_LEAGUE_BUTTONS = 6;

type Props = {
    category: string;
    leagues: LeagueTab[];
    defaultSport: string;
    today: string;
};

// Each sport is its own page. A new key gives a fresh state when the side
// menu moves from one sport to another (Inertia keeps the same component).
export default function AnalysisCenter(props: Props) {
    return <SportPage key={props.category} {...props} />;
}

function SportPage({ category, leagues, defaultSport, today }: Props) {
    const { t } = useT();
    const [sport, setSport] = useState(
        () => storedLeague(category, leagues) ?? defaultSport,
    );
    const [day, setDay] = useState(() => storedDay() ?? today);
    const [data, setData] = useState<Day | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [betting, setBetting] = useState<string | null>(null);
    const [marks, setMarks] = useState<string[]>([]);
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<SortKey>('time');
    const [filter, setFilter] = useState<FilterKey>('all');

    const soccer = category === 'soccer';
    const sportTitle = t(CATEGORY_LABEL[category] ?? category);

    useEffect(() => {
        let live = true;
        requestJson<Day>(gamesRoute.url({ query: { sport, day } }))
            .then((body) => {
                if (!live) {
                    return;
                }

                setData(body);
                setMarks(
                    body.games.filter((g) => g.marked).map((g) => g.espn_id),
                );
            })
            .catch((caught: unknown) => {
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
    }, [sport, day]);

    const closePanel = useCallback(() => setSelected(null), []);
    const closeBets = useCallback(() => setBetting(null), []);

    const setBet = (espnId: string, bet: ChosenBet | null) =>
        setData((current) =>
            current
                ? {
                      ...current,
                      games: current.games.map((g) =>
                          g.espn_id === espnId ? { ...g, bet } : g,
                      ),
                  }
                : current,
        );

    const reset = () => {
        setData(null);
        setError(null);
        closePanel();
        closeBets();
    };

    const changeSport = (next: string) => {
        if (next !== sport) {
            window.localStorage.setItem(leagueKey(category), next);
            setSport(next);
            reset();
        }
    };

    const pickDay = (next: string) => {
        if (next && next !== day) {
            storeDay(next);
            setDay(next);
            reset();
        }
    };

    const toggleMark = (game: Game) => {
        const espnId = game.espn_id;
        const marked = marks.includes(espnId);
        const bet = game.bet ?? null;
        setError(null);

        // A favorite is a game the user is going to bet on: choose the bet now.
        if (!marked && game.state !== 'post') {
            setBetting(espnId);
        }

        // The bet goes away with the star.
        if (marked) {
            setBet(espnId, null);
        }

        setMarks((current) =>
            marked
                ? current.filter((id) => id !== espnId)
                : [...current, espnId],
        );
        requestJson(
            marked ? marksRoute.destroy.url() : marksRoute.store.url(),
            marked ? 'delete' : 'post',
            marked
                ? { sport, espn_id: espnId }
                : { sport, espn_id: espnId, day },
        ).catch(() => {
            setMarks((current) =>
                marked
                    ? [...current, espnId]
                    : current.filter((id) => id !== espnId),
            );

            if (marked) {
                setBet(espnId, bet);
            } else {
                closeBets();
            }

            setError('Failed to save the favorite.');
        });
    };

    const all = useMemo(() => data?.games ?? [], [data]);
    const bettingGame = all.find((g) => g.espn_id === betting);

    const games = useMemo(() => {
        let rows = all;
        const needle = search.trim().toLowerCase();

        if (needle) {
            rows = rows.filter((g) =>
                [g.away.name, g.away.abbr, g.home.name, g.home.abbr].some(
                    (text) => text.toLowerCase().includes(needle),
                ),
            );
        }

        if (filter === 'marked') {
            rows = rows.filter((g) => marks.includes(g.espn_id));
        }

        if (filter === 'injuries') {
            rows = rows.filter(
                (g) =>
                    g.away.top_injury?.importance === 'high' ||
                    g.home.top_injury?.importance === 'high',
            );
        }

        if (filter === 'uneven') {
            rows = rows.filter((g) => unevenStakes(g) != null);
        }

        const sorted = [...rows];
        const gap = (g: Game) =>
            g.away.elo_rank != null && g.home.elo_rank != null
                ? Math.abs(g.away.elo_rank - g.home.elo_rank)
                : -1;

        if (sort === 'rank_gap') {
            sorted.sort((a, b) => gap(b) - gap(a));
        }

        if (sort === 'streak') {
            sorted.sort(
                (a, b) =>
                    Math.max(streakLength(b.away), streakLength(b.home)) -
                    Math.max(streakLength(a.away), streakLength(a.home)),
            );
        }

        if (sort === 'rest') {
            sorted.sort(
                (a, b) =>
                    Math.max(b.away.rest_days ?? 0, b.home.rest_days ?? 0) -
                    Math.max(a.away.rest_days ?? 0, a.home.rest_days ?? 0),
            );
        }

        return sorted;
    }, [all, search, filter, sort, marks]);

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

                {leagues.length > MAX_LEAGUE_BUTTONS ? (
                    <select
                        aria-label={t('League')}
                        value={sport}
                        onChange={(event) => changeSport(event.target.value)}
                        className={`${control} max-w-sm`}
                    >
                        {leagues.map((l) => (
                            <option key={l.sport} value={l.sport}>
                                {l.label}
                            </option>
                        ))}
                    </select>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {leagues.map((l) => (
                            <button
                                key={l.sport}
                                type="button"
                                aria-pressed={sport === l.sport}
                                onClick={() => changeSport(l.sport)}
                                className={chip(sport === l.sport)}
                            >
                                {l.label}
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
                {!data && !error ? (
                    <p className="text-sm text-slate-400">
                        {t('Loading the games.')}
                    </p>
                ) : null}
                {data && all.length === 0 ? (
                    <p className="text-sm text-slate-400">
                        {t('No games on this day.')}
                    </p>
                ) : null}
                {all.length > 0 && games.length === 0 ? (
                    <p className="text-sm text-slate-400">
                        {t('No games match the filters.')}
                    </p>
                ) : null}

                {games.length > 0 ? (
                    <GameTable soccer={soccer}>
                        {games.map((g) => (
                            <GameCard
                                key={g.espn_id}
                                game={g}
                                selected={selected === g.espn_id}
                                marked={marks.includes(g.espn_id)}
                                onAnalyze={() => setSelected(g.espn_id)}
                                onToggle={() => toggleMark(g)}
                                onBets={() => setBetting(g.espn_id)}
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

                {bettingGame ? (
                    <BetsDialog
                        key={`bets:${bettingGame.espn_id}`}
                        sport={sport}
                        day={day}
                        game={bettingGame}
                        chosen={bettingGame.bet ?? null}
                        onChange={(bet) => {
                            setBet(bettingGame.espn_id, bet);
                        }}
                        onClose={closeBets}
                    />
                ) : null}
                {selected ? (
                    <GameDialog
                        key={selected}
                        sport={sport}
                        category={category}
                        day={day}
                        espnId={selected}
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
