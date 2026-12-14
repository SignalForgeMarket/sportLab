// The details window of a favorite: the bets in full and both teams side by
// side, with the numbers the sport pages show in their table. It reads
// nothing: the list already brought the data.

import type { ReactNode } from 'react';
import { useEffect } from 'react';
import { BetPrice, fansOf } from './favorite-card';
import { kickoffText, num, useT } from './i18n';
import {
    LastFive,
    Rank,
    Rest,
    StakesBadge,
    Streak,
    TopInjury,
    UnitRank,
    WeatherChip,
    betterTone,
    pointsDiff,
} from './parts';
import type { Game, Team } from './types';

export function FavoriteDetails({
    game: g,
    soccer,
    userId,
    onAnalyze,
    onClose,
}: {
    game: Game;
    soccer: boolean;
    userId: number;
    onAnalyze: () => void;
    onClose: () => void;
}) {
    const { t, language } = useT();
    const bets = fansOf(g, userId).filter((fan) => fan.bet);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const rows: [string, (team: Team, opponent: Team) => ReactNode][] = [
        ['At stake', (team) => <StakesBadge stakes={team.stakes} />],
        ['Elo rank', (team) => <Rank team={team} />],
        ['Record', (team) => team.record || '—'],
        [
            'Home / road',
            (team) => (
                <>
                    {team.condition_record || '—'}{' '}
                    <span className="text-xs text-slate-500">
                        {t(team.home ? 'home' : 'road')}
                    </span>
                </>
            ),
        ],
        ['Streak', (team) => <Streak team={team} />],
        ['Last 5', (team) => <LastFive team={team} />],
        [
            soccer ? 'Goals for' : 'Points for',
            (team, opponent) => (
                <>
                    <span
                        className={betterTone(
                            team.points_for,
                            opponent.points_for,
                        )}
                    >
                        {num(team.points_for)}
                    </span>{' '}
                    <UnitRank
                        rank={team.offense_rank}
                        teams={team.unit_teams}
                        unit="offense"
                    />
                </>
            ),
        ],
        [
            soccer ? 'Goals against' : 'Points against',
            (team, opponent) => (
                <>
                    <span
                        className={betterTone(
                            team.points_against,
                            opponent.points_against,
                            true,
                        )}
                    >
                        {num(team.points_against)}
                    </span>{' '}
                    <UnitRank
                        rank={team.defense_rank}
                        teams={team.unit_teams}
                        unit="defense"
                    />
                </>
            ),
        ],
        [
            'Difference',
            (team) => {
                const diff = pointsDiff(team);

                return <span className={diff.tone}>{diff.text}</span>;
            },
        ],
        [soccer ? 'Absences' : 'Injuries', (team) => <TopInjury team={team} />],
        ['Rest', (team) => <Rest days={team.rest_days} />],
    ];

    return (
        <>
            <div
                aria-hidden="true"
                onClick={onClose}
                className="fixed inset-0 z-40 bg-black/60"
            />
            <aside
                role="dialog"
                aria-modal="true"
                aria-label={t('Game details')}
                className="fixed top-1/2 left-1/2 z-50 flex max-h-[92vh] w-[96vw] max-w-xl -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl border border-slate-800 bg-slate-950 shadow-2xl"
            >
                <div className="flex items-start justify-between gap-3 border-b border-slate-800 p-4">
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold text-slate-100">
                            {g.away.name} @ {g.home.name}
                        </h2>
                        <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                            <span>
                                {[
                                    kickoffText(g, language),
                                    g.broadcast,
                                    g.venue,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                            <WeatherChip weather={g.weather} />
                        </div>
                    </div>
                    <button
                        type="button"
                        autoFocus
                        aria-label={t('Close')}
                        onClick={onClose}
                        className="rounded-md border border-slate-700 px-2 py-0.5 text-slate-300 hover:bg-slate-800"
                    >
                        ✕
                    </button>
                </div>

                <div className="flex-1 space-y-4 overflow-y-auto p-4">
                    {bets.length > 0 ? (
                        <ul className="space-y-2">
                            {bets.map(({ id, name, bet }) =>
                                bet ? (
                                    <li
                                        key={id}
                                        className="flex items-center justify-between gap-3 rounded-lg border border-slate-800 bg-slate-900/60 px-3 py-2"
                                    >
                                        <div className="min-w-0">
                                            <div className="text-xs text-slate-400">
                                                {[
                                                    name,
                                                    bet.group
                                                        ? t(bet.group)
                                                        : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </div>
                                            <div className="text-sm text-slate-100">
                                                {bet.title ?? bet.ticker}
                                            </div>
                                        </div>
                                        <div className="shrink-0 text-center">
                                            <BetPrice bet={bet} />
                                            {bet.price != null ? (
                                                <div className="mt-1 text-[11px] text-slate-500">
                                                    {t('when chosen')}
                                                </div>
                                            ) : null}
                                        </div>
                                    </li>
                                ) : null,
                            )}
                        </ul>
                    ) : null}

                    <table className="w-full table-fixed text-center text-sm text-slate-200 tabular-nums">
                        <thead>
                            <tr className="text-slate-100">
                                <th scope="col" className="pb-2">
                                    {g.away.abbr}
                                </th>
                                <td className="pb-2 text-xs text-slate-500">
                                    @
                                </td>
                                <th scope="col" className="pb-2">
                                    {g.home.abbr}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map(([label, cell]) => (
                                <tr
                                    key={label}
                                    className="border-t border-slate-800"
                                >
                                    <td className="py-2">
                                        {cell(g.away, g.home)}
                                    </td>
                                    <th
                                        scope="row"
                                        className="px-2 py-2 text-xs font-normal text-slate-400"
                                    >
                                        {t(label)}
                                    </th>
                                    <td className="py-2">
                                        {cell(g.home, g.away)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="border-t border-slate-800 p-4">
                    <button
                        type="button"
                        onClick={onAnalyze}
                        className="w-full rounded-lg border border-emerald-700 bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-500"
                    >
                        {t('Full analysis')}
                    </button>
                </div>
            </aside>
        </>
    );
}
