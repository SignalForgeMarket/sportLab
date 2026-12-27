// Export: the one place to download everything the Analysis Center shows for
// one day (every game of the chosen leagues, with its full detail, its market
// prices and a glossary) as a JSON file, ready to hand to an AI. Backed by
// GET /analysis/export/download (app/Analysis/Export.php).

import { Head } from '@inertiajs/react';
import { Check, Copy, Download } from 'lucide-react';
import { useEffect, useState } from 'react';
import { shiftDay, shortDate, useT } from '@/components/analysis/i18n';
import { SPORTS } from '@/components/analysis/sports';
import type { DayLeagues, LeagueTab } from '@/components/analysis/types';
import { useClipboard } from '@/hooks/use-clipboard';
import { HttpError, requestJson } from '@/lib/http';
import { analysis } from '@/routes';
import { exportMethod } from '@/routes/analysis';
import { download, leagues as exportLeagues } from '@/routes/analysis/export';

type ExportFile = {
    date: string;
    games_count: number;
    leagues: unknown[];
    leagues_without_games: string[];
    leagues_failed: string[];
};

// What to ask the AI, one translated paragraph each. The field names are the
// ones of the file (app/Analysis/Export.php explains them in "about").
const PROMPT = [
    'You are a sports analyst and a professional bettor. As an analyst, you read the statistics in depth and do not get carried away by the name of a team. As a bettor, you compare every option and choose the best ones available. There is always a best option: your job is to find it, not to tell me there is none.',
    'I am attaching the games of the day with their statistics and the Kalshi prices. Read the about section first: it explains every field. Work in this order:',
    '1. As an analyst, choose the games. Without looking at the prices, pick the 5 games where the statistics speak most clearly (Elo rank, attack and defense, home or away, last 5, absences, rest and what each team is playing for). If there are fewer than 5, use them all.',
    '2. As a bettor, choose the bet. In each of those games, go through every market in the file, yes and no, and keep the bet of 60¢ or less (1.67x or more) that best fits the statistics. If the winner is expensive, look in all its other markets, whatever they are. If a game has no bet at that price, replace it with the next best game.',
    '3. Compare those bets and give each one a grade. A: your chance is clearly above its break_even_pct and several facts support it. B: a small edge, or one with doubts. C: the best available, but with no real edge over the price. Do not raise your chance to improve the grade: if it is a C, tell me.',
    'Use only games with state pre and market.status ok. Do not invent data or prices. If a game lacks statistics, say so and lower its grade.',
    'Always give me 3 bets, from different games, the best first: grade, game, bet and side, price (¢ and x), your chance, its break_even_pct, the 2 or 3 facts that support it and the biggest risk. Be clear and direct, one professional to another. Give fewer than 3 only if there are not enough games with bets of 60¢ or less, and tell me how many there were.',
];

const STORAGE_KEY = 'analysis-export-choices';

// The leagues the user turned on or off, by sport. The choice is kept for
// every league, also the ones without games on the day shown.
type Choices = Record<string, boolean>;

function storedChoices(): Choices {
    try {
        const stored = JSON.parse(
            window.localStorage.getItem(STORAGE_KEY) ?? 'null',
        );

        if (stored && typeof stored === 'object' && !Array.isArray(stored)) {
            return stored as Choices;
        }
    } catch {
        // Ignore a broken stored value.
    }

    return {};
}

// By default every league but soccer: many soccer leagues make a first export
// slow, so they are picked on purpose.
function isChosen(choices: Choices, league: LeagueTab): boolean {
    return choices[league.sport] ?? league.category !== 'soccer';
}

export default function ExportPage({ today }: { today: string }) {
    const { t, language } = useT();
    const [day, setDay] = useState(today);
    const [found, setFound] = useState<DayLeagues | null>(null);
    const [leaguesError, setLeaguesError] = useState<string | null>(null);
    const [choices, setChoices] = useState<Choices>(storedChoices);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [done, setDone] = useState<ExportFile | null>(null);
    const [copied, copy] = useClipboard();

    const leagues = found?.leagues ?? [];
    const chosen = leagues
        .filter((l) => isChosen(choices, l))
        .map((l) => l.sport);

    useEffect(() => {
        let live = true;
        requestJson<DayLeagues>(exportLeagues.url({ query: { day } }))
            .then((body) => {
                if (live) {
                    setFound(body);
                }
            })
            .catch((caught: unknown) => {
                if (live) {
                    setLeaguesError(
                        caught instanceof HttpError && caught.status === 403
                            ? 'Admin role required.'
                            : 'Failed to load the leagues.',
                    );
                }
            });

        return () => {
            live = false;
        };
    }, [day]);

    const pickDay = (next: string) => {
        if (next && next !== day) {
            setDay(next);
            setFound(null);
            setLeaguesError(null);
            setError(null);
            setDone(null);
        }
    };

    const prompt = PROMPT.map(t).join('\n\n');

    const choose = (sports: string[], on: boolean) => {
        const next = { ...choices };
        sports.forEach((sport) => {
            next[sport] = on;
        });
        setChoices(next);
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    };

    const run = async () => {
        setBusy(true);
        setError(null);
        setDone(null);

        try {
            const query = new URLSearchParams({ day });
            chosen.forEach((sport) => query.append('sports[]', sport));
            const body = await requestJson<ExportFile>(
                `${download.url()}?${query.toString()}`,
            );
            // Without indentation: a third of the size for the AI to read.
            const blob = new Blob([JSON.stringify(body)], {
                type: 'application/json',
            });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `analysis-center-${body.date}.json`;
            link.click();
            URL.revokeObjectURL(link.href);
            setDone(body);
        } catch (caught: unknown) {
            setError(
                caught instanceof HttpError && caught.status === 403
                    ? 'Admin role required.'
                    : 'The export failed. Try again, or pick fewer leagues.',
            );
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Head title={t('Export data')} />
            <div className="analysis-center flex max-w-4xl min-w-0 flex-col gap-4 p-4 text-slate-100 sm:p-6">
                <div>
                    <h1 className="text-2xl font-bold text-slate-100">
                        {t('Export data')}
                    </h1>
                    <p className="mt-1 text-sm text-slate-400">
                        {t(
                            'Download everything the Analysis Center has for one day in a single JSON file: every game of the leagues you pick, with its full detail, the current Kalshi prices and a glossary of every field. Hand it to an AI to look for the best offer.',
                        )}
                    </p>
                </div>

                <section className="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
                    <h2 className="mb-2 text-xs font-semibold tracking-wide text-slate-400 uppercase">
                        {t('Day')}
                    </h2>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <input
                            type="date"
                            aria-label={t('Day')}
                            value={day}
                            onChange={(event) => pickDay(event.target.value)}
                            className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-slate-100"
                        />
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
                    </div>
                </section>

                <section className="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
                    <h2 className="mb-3 text-xs font-semibold tracking-wide text-slate-400 uppercase">
                        {t('Leagues')}
                    </h2>
                    {leaguesError ? (
                        <p className="text-sm text-red-300">
                            {t(leaguesError)}
                        </p>
                    ) : found === null ? (
                        <p className="text-sm text-slate-400">
                            {t('Looking for the leagues with games…')}
                        </p>
                    ) : leagues.length === 0 && found.failed.length === 0 ? (
                        <p className="text-sm text-slate-400">
                            {t('No league has games on this day.')}
                        </p>
                    ) : null}
                    <div className="flex flex-col gap-4">
                        {SPORTS.map(({ category, title, icon: Icon }) => {
                            const group = leagues.filter(
                                (l) => l.category === category,
                            );

                            if (group.length === 0) {
                                return null;
                            }

                            const all = group.every((l) =>
                                chosen.includes(l.sport),
                            );

                            return (
                                <div key={category}>
                                    <div className="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-200">
                                        <Icon className="h-4 w-4" />
                                        {t(title)}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                choose(
                                                    group.map((l) => l.sport),
                                                    !all,
                                                )
                                            }
                                            className="ml-1 rounded-md border border-slate-700 px-2 py-0.5 text-xs font-normal text-slate-400"
                                        >
                                            {t(all ? 'None' : 'All')}
                                        </button>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {group.map((l) => {
                                            const on = chosen.includes(l.sport);

                                            return (
                                                <button
                                                    key={l.sport}
                                                    type="button"
                                                    aria-pressed={on}
                                                    onClick={() =>
                                                        choose([l.sport], !on)
                                                    }
                                                    className={`rounded-lg border px-2.5 py-1 text-xs ${
                                                        on
                                                            ? 'border-emerald-500 bg-emerald-600/20 font-semibold text-emerald-300'
                                                            : 'border-slate-700 text-slate-400'
                                                    }`}
                                                >
                                                    {l.label} ({l.games})
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                    {found && found.failed.length > 0 ? (
                        <p className="mt-3 text-xs text-slate-500">
                            {t('Could not be read:')} {found.failed.join(', ')}.
                        </p>
                    ) : null}
                </section>

                <div className="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        disabled={busy || chosen.length === 0}
                        onClick={run}
                        className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        <Download className="h-4 w-4" />
                        {busy ? t('Preparing the file…') : t('Download JSON')}
                    </button>
                    <span className="text-xs text-slate-500">
                        {t('Leagues picked:')} {chosen.length}
                    </span>
                </div>
                {busy ? (
                    <p className="text-xs text-slate-500">
                        {t(
                            'The first export of a day reads the box scores of many earlier games from ESPN and can take a minute or two. Later exports are fast.',
                        )}
                    </p>
                ) : null}
                {error ? (
                    <p className="rounded-lg border border-red-900 bg-red-950/40 px-3 py-2 text-sm text-red-300">
                        {t(error)}
                    </p>
                ) : null}
                {done ? (
                    <p className="rounded-lg border border-emerald-900 bg-emerald-950/30 px-3 py-2 text-sm text-emerald-300">
                        {t('Downloaded:')} {done.games_count} {t('games in')}{' '}
                        {done.leagues.length} {t('leagues')} ({done.date}).
                        {done.leagues_without_games.length > 0
                            ? ` ${t('No games:')} ${done.leagues_without_games.join(', ')}.`
                            : ''}
                        {done.leagues_failed.length > 0
                            ? ` ${t('Could not be read:')} ${done.leagues_failed.join(', ')}.`
                            : ''}
                    </p>
                ) : null}

                <section className="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <h2 className="text-xs font-semibold tracking-wide text-slate-400 uppercase">
                            {t('Prompt for the AI')}
                        </h2>
                        <button
                            type="button"
                            onClick={() => copy(prompt)}
                            className="inline-flex items-center gap-1.5 rounded-md border border-slate-700 px-2 py-1 text-xs text-slate-300"
                        >
                            {copied === prompt ? (
                                <Check className="h-3.5 w-3.5" />
                            ) : (
                                <Copy className="h-3.5 w-3.5" />
                            )}
                            {t(copied === prompt ? 'Copied' : 'Copy')}
                        </button>
                    </div>
                    <p className="text-sm whitespace-pre-line text-slate-300">
                        {prompt}
                    </p>
                    <p className="mt-2 text-xs text-slate-500">
                        {t(
                            'Attach the downloaded file to your conversation with the AI and paste this prompt. The prices move: download the file again just before you ask, and check the price on Kalshi. The answer is the AI’s reading of the data, not a prediction from this app.',
                        )}
                    </p>
                </section>
            </div>
        </>
    );
}

ExportPage.layout = {
    breadcrumbs: [
        { title: 'Analysis Center', href: analysis() },
        { title: 'Export data', href: exportMethod() },
    ],
};
