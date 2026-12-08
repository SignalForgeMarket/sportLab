// Export: the one place to download everything the Analysis Center shows for
// one day (every game of the chosen leagues, with its full detail and a
// glossary) as a JSON file, ready to hand to an AI. Backed by
// GET /analysis/export/download (app/Analysis/Export.php).

import { Head } from '@inertiajs/react';
import { Check, Copy, Download } from 'lucide-react';
import { useState } from 'react';
import { shiftDay, shortDate, useT } from '@/components/analysis/i18n';
import { SPORTS } from '@/components/analysis/sports';
import type { LeagueTab } from '@/components/analysis/types';
import { useClipboard } from '@/hooks/use-clipboard';
import { HttpError, requestJson } from '@/lib/http';
import { analysis } from '@/routes';
import { exportMethod } from '@/routes/analysis';
import { download } from '@/routes/analysis/export';

type Props = {
    leagues: LeagueTab[];
    today: string;
};

type ExportFile = {
    date: string;
    games_count: number;
    leagues: unknown[];
    leagues_without_games: string[];
    leagues_failed: string[];
};

const STORAGE_KEY = 'analysis-export-leagues';

// By default every league but soccer: the 35 soccer leagues make a first
// export slow, so they are picked on purpose.
function initialLeagues(leagues: LeagueTab[]): string[] {
    try {
        const stored = JSON.parse(
            window.localStorage.getItem(STORAGE_KEY) ?? 'null',
        );

        if (Array.isArray(stored)) {
            const known = new Set(leagues.map((l) => l.sport));

            return stored.filter(
                (s): s is string => typeof s === 'string' && known.has(s),
            );
        }
    } catch {
        // Ignore a broken stored value.
    }

    return leagues.filter((l) => l.category !== 'soccer').map((l) => l.sport);
}

export default function ExportPage({ leagues, today }: Props) {
    const { t, language } = useT();
    const [day, setDay] = useState(today);
    const [chosen, setChosen] = useState<string[]>(() =>
        initialLeagues(leagues),
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [done, setDone] = useState<ExportFile | null>(null);
    const [copied, copy] = useClipboard();

    const prompt = t(
        'I am attaching a JSON file with every game of the day and all the data our Analysis Center has on each one (the about section explains every field). Based only on this data, which game do you consider the safest of the day, and why? Rank your top 3, cite the data behind each pick, and say what could go wrong.',
    );

    const save = (next: string[]) => {
        setChosen(next);
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    };
    const toggle = (sport: string) =>
        save(
            chosen.includes(sport)
                ? chosen.filter((s) => s !== sport)
                : [...chosen, sport],
        );
    const setGroup = (category: string, on: boolean) => {
        const group = leagues
            .filter((l) => l.category === category)
            .map((l) => l.sport);
        save(
            on
                ? [...new Set([...chosen, ...group])]
                : chosen.filter((s) => !group.includes(s)),
        );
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
            const blob = new Blob([JSON.stringify(body, null, 2)], {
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
                            'Download everything the Analysis Center has for one day in a single JSON file: every game of the leagues you pick, with its full detail and a glossary of every field. Hand it to an AI to ask about the day.',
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
                            onChange={(event) =>
                                event.target.value && setDay(event.target.value)
                            }
                            className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-slate-100"
                        />
                        {[0, 1, 2].map((offset) => {
                            const value = shiftDay(today, offset);

                            return (
                                <button
                                    key={offset}
                                    type="button"
                                    aria-pressed={day === value}
                                    onClick={() => setDay(value)}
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
                                                setGroup(category, !all)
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
                                                        toggle(l.sport)
                                                    }
                                                    className={`rounded-lg border px-2.5 py-1 text-xs ${
                                                        on
                                                            ? 'border-emerald-500 bg-emerald-600/20 font-semibold text-emerald-300'
                                                            : 'border-slate-700 text-slate-400'
                                                    }`}
                                                >
                                                    {l.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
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
                    <p className="text-sm text-slate-300">{prompt}</p>
                    <p className="mt-2 text-xs text-slate-500">
                        {t(
                            'Attach the downloaded file to your conversation with the AI and paste this prompt. The answer is the AI’s reading of the data, not a prediction from this app.',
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
