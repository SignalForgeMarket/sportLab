// A favorite game as a card: the bet goes first, the teams are the context.
// Everything else about the game waits in FavoriteDetails.

import { cents, times } from './bets-dialog';
import { kickoffTime, useT } from './i18n';
import type { ChosenBet, Fan, Game } from './types';

// The longest title, in letters, that gets the big size.
const BIG_TITLE = 28;

/**
 * Kalshi's title of a bet, cut to what fits in a card. A title in another
 * form stays whole.
 */
export function shortBetTitle(title: string): string {
    const text = title.trim().replace(/\?$/, '');
    const total = text.match(
        /^(?:Full Game: |Will there be |Will )?over ([\d.]+) (?:1H |2H )?(?:points|goals)(?: be)? scored$/i,
    );

    if (total) {
        return `Over ${total[1]}`;
    }

    const teamTotal = text.match(
        /^([^:]+) over ([\d.]+) (?:points|goals) scored$/i,
    );

    if (teamTotal) {
        return `${teamTotal[1]}: over ${teamTotal[2]}`;
    }

    const spread = text.match(
        /^([^:]+) wins by over ([\d.]+) (?:points|goals)$/i,
    );

    if (spread) {
        return `${spread[1]} -${spread[2]}`;
    }

    return text.match(/^([^:]+) wins$/i)?.[1] ?? text;
}

/** The fans of a game, the signed-in user first. */
export function fansOf(game: Game, userId: number): Fan[] {
    const fans = game.favorited_by ?? [];

    return [
        ...fans.filter((fan) => fan.id === userId),
        ...fans.filter((fan) => fan.id !== userId),
    ];
}

export function BetPrice({ bet }: { bet: ChosenBet }) {
    const { t } = useT();

    return (
        <span
            className={`shrink-0 rounded-lg px-3 py-1 text-base font-semibold whitespace-nowrap tabular-nums ${
                bet.side === 'no'
                    ? 'bg-red-950/50 text-red-300'
                    : 'bg-emerald-950/50 text-emerald-300'
            }`}
        >
            {t(bet.side === 'no' ? 'No' : 'Yes')}
            {bet.price != null ? ` ${cents(bet.price)}` : ''}
            {bet.price != null ? (
                <span className="ml-1.5 text-sm font-normal">
                    {times(bet.price)}
                </span>
            ) : null}
        </span>
    );
}

export function FavoriteCard({
    game: g,
    league,
    userId,
    onDetails,
    onToggle,
    onBets,
    onRemoveBet,
}: {
    game: Game;
    league: string;
    userId: number;
    onDetails: () => void;
    onToggle: () => void;
    onBets: () => void;
    /** Removes one of the signed-in user's own bets; the star stays. */
    onRemoveBet: (ticker: string) => void;
}) {
    const { t, language } = useT();
    const marked = g.marked === true;
    const fans = fansOf(g, userId);
    const bets = fans.flatMap((fan) =>
        fan.bets.map((bet) => ({
            id: fan.id,
            name: fan.name,
            bet,
            title: shortBetTitle(bet.title ?? bet.ticker),
        })),
    );
    const button =
        'rounded-lg border border-slate-700 px-3 py-1.5 text-sm font-medium text-slate-100 hover:bg-slate-800';

    return (
        <article
            aria-label={`${g.away.name} @ ${g.home.name}`}
            className="flex min-w-0 flex-col rounded-xl border border-slate-700 bg-slate-900/60"
        >
            <div className="flex items-center justify-between gap-3 border-b border-slate-800 px-4 py-3">
                <h2 className="font-semibold whitespace-nowrap text-slate-100">
                    {g.away.abbr} @ {g.home.abbr}
                </h2>
                <span className="truncate text-xs text-slate-400">
                    {[league, kickoffTime(g, language), g.broadcast]
                        .filter(Boolean)
                        .join(' · ')}
                </span>
            </div>

            <div className="flex flex-1 flex-col justify-between gap-4 px-4 py-3">
                {bets.length === 0 ? (
                    <p className="py-1 text-lg font-semibold text-slate-400">
                        {t('No bet chosen')}
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {bets.map(({ id, name, bet, title }, index) => (
                            <li key={`${id}:${bet.ticker}`}>
                                <div className="text-xs text-slate-400">
                                    {[
                                        fans.length > 1 ? name : null,
                                        bet.group ? t(bet.group) : null,
                                        bet.title?.startsWith('Full Game:')
                                            ? t('full game')
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </div>
                                <div className="mt-0.5 flex items-center justify-between gap-3">
                                    <span
                                        title={bet.title ?? undefined}
                                        className={`min-w-0 font-semibold break-words text-slate-100 ${
                                            index === 0 &&
                                            title.length <= BIG_TITLE
                                                ? 'text-xl'
                                                : 'text-base'
                                        }`}
                                    >
                                        {title}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1.5">
                                        <BetPrice bet={bet} />
                                        {id === userId ? (
                                            <button
                                                type="button"
                                                aria-label={t('Remove bet')}
                                                title={t('Remove bet')}
                                                onClick={() =>
                                                    onRemoveBet(bet.ticker)
                                                }
                                                className="rounded-md border border-slate-700 px-2 py-1 text-sm leading-none text-slate-400 hover:border-red-700 hover:text-red-300"
                                            >
                                                ✕
                                            </button>
                                        ) : null}
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="space-y-0.5 text-sm text-slate-400">
                    {[g.away, g.home].map((team) => (
                        <div
                            key={team.id}
                            className="flex justify-between gap-3"
                        >
                            <span className="truncate">{team.name}</span>
                            <span className="tabular-nums">
                                {team.record || '—'}
                            </span>
                        </div>
                    ))}
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 px-4 py-3">
                <div className="flex min-w-0 items-center gap-1.5 text-sm text-slate-400">
                    <button
                        type="button"
                        aria-pressed={marked}
                        aria-label={t('My favorite')}
                        title={t(
                            marked ? 'Remove my favorite' : 'Add my favorite',
                        )}
                        onClick={onToggle}
                        className={`rounded px-1 text-lg leading-none ${
                            marked
                                ? 'text-emerald-400'
                                : 'text-slate-500 hover:text-emerald-400'
                        }`}
                    >
                        {marked ? '★' : '☆'}
                    </button>
                    <span className="truncate">
                        {fans.map((fan) => fan.name).join(', ')}
                    </span>
                </div>
                <div className="ml-auto flex gap-2">
                    {marked ? (
                        <button
                            type="button"
                            onClick={onBets}
                            className={button}
                        >
                            {t(g.bets?.length ? 'Edit bets' : 'Choose bet')}
                        </button>
                    ) : null}
                    <button
                        type="button"
                        onClick={onDetails}
                        className={button}
                    >
                        {t('See details')}
                    </button>
                </div>
            </div>
        </article>
    );
}
