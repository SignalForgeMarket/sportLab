// Analysis Center: an admin reads every game of one league on one day
// (US Eastern) before deciding which ones to follow. Backed by
// GET /analysis/games and GET /analysis/games/{espnId}
// (app/Http/Controllers/AnalysisCenterController.php). Elo is shown only as
// a rank. Nothing on this page places a bet.

import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { DetailPanel } from '@/components/analysis/detail-panel';
import {
    kickoffText,
    shiftDay,
    shortDate,
    useT,
} from '@/components/analysis/i18n';
import {
    COLS,
    TeamRow,
    WeatherChip,
    streakLength,
    unevenStakes,
} from '@/components/analysis/parts';
import type { Day, Detail, Game, LeagueTab } from '@/components/analysis/types';
import type { Language } from '@/hooks/use-language';
import { useLanguage } from '@/hooks/use-language';
import { HttpError, requestJson } from '@/lib/http';
import { SPORTS } from '@/components/analysis/sports';
import { analysis } from '@/routes';
import { games as gamesRoute, show as showRoute } from '@/routes/analysis';
import marksRoute from '@/routes/analysis/marks';

type SortKey = 'time' | 'rank_gap' | 'streak' | 'rest';
type FilterKey = 'all' | 'marked' | 'injuries' | 'uneven';

const CATEGORY_LABEL: Record<string, string> = Object.fromEntries(
    SPORTS.map((item) => [item.category, item.title]),
);

// The last league picked in each sport (local storage) and the day picked in
// this browser tab (session storage), so moving between sports keeps both.
const leagueKey = (category: string) => `analysis_league_${category}`;
const DAY_KEY = 'analysis_day';

function storedLeague(category: string, leagues: LeagueTab[]): string | null {
    const value = window.localStorage.getItem(leagueKey(category));

    return leagues.some((l) => l.sport === value) ? value : null;
}

function storedDay(): string | null {
    const value = window.sessionStorage.getItem(DAY_KEY);

    return value && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null;
}

// A category with more leagues than this picks its league from a list.
const MAX_LEAGUE_BUTTONS = 6;

type Props = {
    category: string;
    leagues: LeagueTab[];
    defaultSport: string;
    today: string;
};

function LanguageSwitch() {
    const { language, setLanguage } = useLanguage();
    const { t } = useT();

    return (
        <div
            role="group"
            aria-label={t('Language')}
            className="flex overflow-hidden rounded-lg border border-slate-700 text-xs"
        >
            {(['en', 'es'] as Language[]).map((code) => (
                <button
                    key={code}
                    type="button"
                    aria-pressed={language === code}
                    onClick={() => setLanguage(code)}
                    className={`px-2 py-1 font-semibold uppercase ${
                        language === code
                            ? 'bg-emerald-600 text-white'
                            : 'text-slate-300'
                    }`}
                >
                    {code}
                </button>
            ))}
        </div>
    );
}

// Each sport is its own page. A new key gives a fresh state when the side
// menu moves from one sport to another (Inertia keeps the same component).
export default function AnalysisCenter(props: Props) {
    return <SportPage key={props.category} {...props} />;
}

function SportPage({ category, leagues, defaultSport, today }: Props) {
    const { t, language } = useT();
    const [sport, setSport] = useState(
        () => storedLeague(category, leagues) ?? defaultSport,
    );
    const [day, setDay] = useState(() => storedDay() ?? today);
    const [data, setData] = useState<Day | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [detail, setDetail] = useState<Detail | null>(null);
    const [detailError, setDetailError] = useState<string | null>(null);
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

    useEffect(() => {
        if (!selected) {
            return;
        }

        let live = true;
        requestJson<Detail>(showRoute.url(selected, { query: { sport, day } }))
            .then((body) => {
                if (live) {
                    setDetail(body);
                }
            })
            .catch(() => {
                if (live) {
                    setDetailError('Failed to load the game.');
                }
            });

        return () => {
            live = false;
        };
    }, [selected, sport, day]);

    const closePanel = useCallback(() => {
        setSelected(null);
        setDetail(null);
        setDetailError(null);
    }, []);

    useEffect(() => {
        if (!selected) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                closePanel();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [selected, closePanel]);

    const reset = () => {
        setData(null);
        setError(null);
        closePanel();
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
            window.sessionStorage.setItem(DAY_KEY, next);
            setDay(next);
            reset();
        }
    };

    const openPanel = (espnId: string) => {
        setDetail(null);
        setDetailError(null);
        setSelected(espnId);
    };

    const toggleMark = (espnId: string) => {
        const marked = marks.includes(espnId);
        setMarks((current) =>
            marked
                ? current.filter((id) => id !== espnId)
                : [...current, espnId],
        );
        requestJson(
            marked ? marksRoute.destroy.url() : marksRoute.store.url(),
            marked ? 'delete' : 'post',
            { sport, espn_id: espnId },
        ).catch(() => {
            setMarks((current) =>
                marked
                    ? [...current, espnId]
                    : current.filter((id) => id !== espnId),
            );
            setError('Failed to save the mark.');
        });
    };

    const all = useMemo(() => data?.games ?? [], [data]);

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
                        <button
                            type="button"
                            aria-label={t('Previous day')}
                            onClick={() => pickDay(shiftDay(day, -1))}
                            className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1"
                        >
                            ‹
                        </button>
                        <input
                            type="date"
                            aria-label={t('Day')}
                            value={day}
                            onChange={(event) => pickDay(event.target.value)}
                            className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-slate-100"
                        />
                        <button
                            type="button"
                            aria-label={t('Next day')}
                            onClick={() => pickDay(shiftDay(day, 1))}
                            className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1"
                        >
                            ›
                        </button>
                        {[0, 1, 2].map((offset) => {
                            const value = shiftDay(today, offset);

                            return (
                                <button
                                    key={offset}
                                    type="button"
                                    aria-pressed={day === value}
                                    onClick={() => pickDay(value)}
                                    className={`rounded-lg border px-2 py-1 ${
                                        day === value
                                            ? 'border-emerald-500 bg-emerald-600 font-semibold text-white'
                                            : 'border-slate-700 text-slate-300'
                                    }`}
                                >
                                    {offset === 0
                                        ? t('Today')
                                        : offset === 1
                                          ? t('Tomorrow')
                                          : shortDate(value, language)}
                                </button>
                            );
                        })}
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
                        <option value="marked">{t('Marked only')}</option>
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
                    <div className="overflow-x-auto">
                        <div className="min-w-[880px]">
                            <div
                                className={`${COLS} px-4 pb-1 text-[11px] tracking-wide text-slate-500 uppercase`}
                            >
                                <div>{t('Condition')}</div>
                                <div>{t('Team')}</div>
                                <div>{t('At stake')}</div>
                                <div>{t('Elo rank')}</div>
                                <div>{t('Record')}</div>
                                <div>{t('Home / road')}</div>
                                <div>{t('Streak')}</div>
                                <div>{t('Last 5')}</div>
                                <div>{t(soccer ? 'GF' : 'PF')}</div>
                                <div>{t(soccer ? 'GA' : 'PA')}</div>
                                <div>{t('Diff.')}</div>
                                <div>{t(soccer ? 'Absences' : 'Injuries')}</div>
                                <div>{t('Rest')}</div>
                            </div>
                            {games.map((g) => {
                                const marked = marks.includes(g.espn_id);
                                const uneven = unevenStakes(g);

                                return (
                                    <div
                                        key={g.espn_id}
                                        className={`mb-2 overflow-hidden rounded-xl bg-slate-900/60 ${
                                            selected === g.espn_id
                                                ? 'border-2 border-emerald-500'
                                                : 'border border-slate-800'
                                        }`}
                                    >
                                        <div className="flex flex-wrap items-center gap-2 bg-slate-950/60 px-4 py-1.5 text-xs text-slate-400">
                                            <span>
                                                {kickoffText(g, language)}
                                            </span>
                                            {g.broadcast ? (
                                                <span>· {g.broadcast}</span>
                                            ) : null}
                                            {g.venue ? (
                                                <span>· {g.venue}</span>
                                            ) : null}
                                            <WeatherChip weather={g.weather} />
                                            {uneven ? (
                                                <span className="rounded-md bg-red-950/50 px-2 py-0.5 font-semibold text-red-300">
                                                    ⚠ {t('Uneven stakes:')}{' '}
                                                    {uneven.abbr}{' '}
                                                    {t('needs it more')}
                                                </span>
                                            ) : null}
                                            <span className="ml-auto flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openPanel(g.espn_id)
                                                    }
                                                    className="rounded-md border border-emerald-700 bg-emerald-600 px-2 py-0.5 font-semibold text-white hover:bg-emerald-500"
                                                >
                                                    {t('Analyze')}
                                                </button>
                                                <button
                                                    type="button"
                                                    aria-pressed={marked}
                                                    onClick={() =>
                                                        toggleMark(g.espn_id)
                                                    }
                                                    className={`rounded-md border px-2 py-0.5 ${
                                                        marked
                                                            ? 'border-emerald-700 bg-emerald-950/50 text-emerald-300'
                                                            : 'border-slate-700 text-slate-300'
                                                    }`}
                                                >
                                                    {t(
                                                        marked
                                                            ? '★ Marked'
                                                            : '☆ Mark',
                                                    )}
                                                </button>
                                            </span>
                                        </div>
                                        <TeamRow
                                            team={g.away}
                                            opponent={g.home}
                                        />
                                        <div className="border-t border-slate-800" />
                                        <TeamRow
                                            team={g.home}
                                            opponent={g.away}
                                        />
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ) : null}
                <p className="text-xs text-slate-500">
                    {t(
                        soccer
                            ? 'Elo rank: the team’s place in our Elo model for this league (1 is the best). GF and GA: average goals for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Absences: regular starters missing from the published lineup. Last 5: the newest game is on the left.'
                            : 'Elo rank: the team’s place in our Elo model (1 is the best). PF and PA: average points for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Rest: days since the last game. Last 5: the newest game is on the left.',
                    )}
                </p>

                {selected ? (
                    <>
                        <div
                            aria-hidden="true"
                            onClick={closePanel}
                            className="fixed inset-0 z-40 bg-black/60"
                        />
                        <aside
                            role="dialog"
                            aria-modal="true"
                            aria-label={t('Game analysis')}
                            className="fixed top-1/2 left-1/2 z-50 max-h-[92vh] w-[96vw] max-w-[1400px] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl border border-slate-800 bg-slate-950 p-5 shadow-2xl"
                        >
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="text-sm font-semibold text-slate-200">
                                    {t('Game analysis')}
                                </h2>
                                <button
                                    type="button"
                                    aria-label={t('Close')}
                                    onClick={closePanel}
                                    className="rounded-md border border-slate-700 px-2 py-0.5 text-slate-300 hover:bg-slate-800"
                                >
                                    ✕
                                </button>
                            </div>
                            {detailError ? (
                                <div className="rounded-xl border border-red-900/40 bg-red-950/30 p-4 text-sm text-red-300">
                                    {t(detailError)}
                                </div>
                            ) : null}
                            {!detail && !detailError ? (
                                <p className="text-sm text-slate-400">
                                    {t('Loading the game.')}
                                </p>
                            ) : null}
                            {detail ? (
                                <DetailPanel
                                    key={detail.game.espn_id}
                                    detail={detail}
                                    category={category}
                                />
                            ) : null}
                        </aside>
                    </>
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
