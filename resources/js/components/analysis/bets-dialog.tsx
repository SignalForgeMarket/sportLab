// The Kalshi window: every open bet of one favorite game, with the price of
// each side. It opens when a user stars a game, because a favorite is the
// game (or the team) the user is going to bet on. The choice is only a note
// here: the user places the bet on Kalshi. Backed by /analysis/bets
// (app/Http/Controllers/GameBetController.php).

import { useEffect, useMemo, useState } from 'react';
import { HttpError, requestJson } from '@/lib/http';
import betsRoute from '@/routes/analysis/bets';
import { useT } from './i18n';
import type {
    Bet,
    BetGroup,
    BetSide,
    ChosenBet,
    Game,
    GameBets,
} from './types';

// A group with every line can hold more than a thousand bets.
const ROWS = 40;

const STATUS_TEXT: Record<Exclude<GameBets['status'], 'ok'>, string> = {
    not_listed: 'Kalshi has no open bets for this game now.',
    unsupported: 'Kalshi has no bets for this league.',
    unavailable: 'Kalshi did not answer. Try again in a moment.',
};

export const cents = (price: number) => `${Number(price.toFixed(2))}¢`;

/** What each dollar pays if the bet wins, before the fee: 50¢ is 2.00x. */
export const times = (price: number) => {
    const value = 100 / price;

    return `${value.toFixed(value < 10 ? 2 : 1)}x`;
};

// The highest price, in cents, the user looks for.
const MAX_PRICE = 60;

export function ChosenBetText({ bet }: { bet: ChosenBet }) {
    const { t } = useT();

    return (
        <>
            {bet.group ? `${t(bet.group)}: ` : ''}
            {bet.title} · {t(bet.side === 'no' ? 'No' : 'Yes')}
            {bet.price != null
                ? ` · ${cents(bet.price)} · ${times(bet.price)}`
                : ''}
        </>
    );
}

export function BetsDialog({
    sport,
    day,
    game,
    chosen,
    onChange,
    onClose,
}: {
    sport: string;
    day: string;
    game: Game;
    /** Every bet the user chose for this game. */
    chosen: ChosenBet[];
    onChange: (bets: ChosenBet[]) => void;
    onClose: () => void;
}) {
    const { t } = useT();
    const [data, setData] = useState<GameBets | null>(null);
    const [attempt, setAttempt] = useState(0);
    const [side, setSide] = useState<'all' | 'away' | 'home'>('all');
    const [search, setSearch] = useState('');
    const [toggled, setToggled] = useState<Record<string, boolean>>({});
    const [full, setFull] = useState<Record<string, boolean>>({});
    const [cheap, setCheap] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const espnId = game.espn_id;

    useEffect(() => {
        let live = true;
        const show = (body: GameBets) => {
            if (live) {
                setData(body);
            }
        };
        requestJson<GameBets>(
            betsRoute.index.url({ query: { sport, day, espn_id: espnId } }),
        )
            .then(show)
            .catch(() =>
                show({
                    status: 'unavailable',
                    url: null,
                    partial: false,
                    groups: [],
                }),
            );

        return () => {
            live = false;
        };
    }, [sport, day, espnId, attempt]);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const needle = search.trim().toLowerCase();

    const groups = useMemo(
        () =>
            (data?.groups ?? [])
                .map((group) => ({
                    ...group,
                    bets: group.bets.filter(
                        (bet) =>
                            (side === 'all' || bet.team === side) &&
                            (needle === '' ||
                                `${group.title} ${t(group.title)} ${bet.title}`
                                    .toLowerCase()
                                    .includes(needle)),
                    ),
                }))
                .filter((group) => group.bets.length > 0),
        [data, side, needle, t],
    );

    const reload = () => {
        setData(null);
        setError(null);
        setAttempt((n) => n + 1);
    };

    // A bet is added to the ones already chosen; the same side again removes
    // it, and the other side of the same market replaces it.
    const choose = (bet: Bet, betSide: BetSide) => {
        if (
            chosen.some(
                (now) => now.ticker === bet.ticker && now.side === betSide,
            )
        ) {
            remove(bet.ticker);

            return;
        }

        setSaving(true);
        setError(null);
        requestJson<{ bets: ChosenBet[] }>(betsRoute.store.url(), 'post', {
            sport,
            day,
            espn_id: espnId,
            ticker: bet.ticker,
            side: betSide,
        })
            .then((body) => onChange(body.bets))
            .catch((caught: unknown) =>
                setError(
                    caught instanceof HttpError && caught.status === 422
                        ? 'This bet is not open any more. Update the prices.'
                        : 'Failed to save the bet.',
                ),
            )
            .finally(() => setSaving(false));
    };

    const remove = (ticker: string) => {
        setSaving(true);
        setError(null);
        requestJson<{ bets: ChosenBet[] }>(betsRoute.destroy.url(), 'delete', {
            sport,
            espn_id: espnId,
            ticker,
        })
            .then((body) => onChange(body.bets))
            .catch(() => setError('Failed to save the bet.'))
            .finally(() => setSaving(false));
    };

    const chip = (active: boolean) =>
        `rounded-lg border px-3 py-1.5 text-sm ${
            active
                ? 'border-emerald-500 bg-emerald-600 font-semibold text-white'
                : 'border-slate-700 text-slate-300'
        }`;

    const url = chosen[0]?.url ?? data?.url;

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
                aria-label={t('Kalshi bets')}
                className="fixed top-1/2 left-1/2 z-50 flex max-h-[92vh] w-[96vw] max-w-3xl -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl border border-slate-800 bg-slate-950 shadow-2xl"
            >
                <div className="flex items-start justify-between gap-3 border-b border-slate-800 p-4">
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold text-slate-100">
                            {t('Kalshi bets')}: {game.away.name} @{' '}
                            {game.home.name}
                        </h2>
                        <p className="mt-0.5 text-xs text-slate-400">
                            {t(
                                'Choose the bets you are going to make, one or more. They are saved with your favorite; you place them yourself on Kalshi.',
                            )}
                        </p>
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

                {data?.status === 'ok' ? (
                    <div className="flex flex-wrap items-center gap-2 border-b border-slate-800 p-4">
                        {(['all', 'away', 'home'] as const).map((value) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={side === value}
                                onClick={() => setSide(value)}
                                className={chip(side === value)}
                            >
                                {value === 'all'
                                    ? t('All bets')
                                    : game[value].name}
                            </button>
                        ))}
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={t('Search bet or player')}
                            aria-label={t('Search bet or player')}
                            className="min-w-40 flex-1 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-sm text-slate-100"
                        />
                        <button
                            type="button"
                            aria-pressed={cheap}
                            onClick={() => setCheap((on) => !on)}
                            className={chip(cheap)}
                        >
                            {t('Only')} ≤ {cents(MAX_PRICE)} (≥{' '}
                            {times(MAX_PRICE)})
                        </button>
                        <button
                            type="button"
                            onClick={reload}
                            className={chip(false)}
                        >
                            {t('Update prices')}
                        </button>
                    </div>
                ) : null}

                <div className="min-h-32 flex-1 space-y-2 overflow-y-auto p-4">
                    {!data ? (
                        <p className="text-sm text-slate-400">
                            {t('Loading the Kalshi bets.')}
                        </p>
                    ) : null}
                    {data && data.status !== 'ok' ? (
                        <div className="space-y-3 text-sm text-slate-300">
                            <p>{t(STATUS_TEXT[data.status])}</p>
                            {data.status === 'unavailable' ? (
                                <button
                                    type="button"
                                    onClick={reload}
                                    className={chip(false)}
                                >
                                    {t('Try again')}
                                </button>
                            ) : null}
                        </div>
                    ) : null}
                    {data?.partial ? (
                        <p className="text-sm text-amber-300">
                            {t(
                                'Some bets could not be read. Update the prices to see all of them.',
                            )}
                        </p>
                    ) : null}
                    {data?.status === 'ok' && groups.length === 0 ? (
                        <p className="text-sm text-slate-400">
                            {t('No bets match the filters.')}
                        </p>
                    ) : null}
                    {groups.map((group) => (
                        <Group
                            key={group.ticker}
                            group={group}
                            open={
                                toggled[group.ticker] ??
                                // Closed until the user opens it or searches.
                                needle !== ''
                            }
                            full={full[group.ticker] === true}
                            chosen={chosen}
                            cheap={cheap}
                            disabled={saving}
                            onToggle={(open) =>
                                setToggled((now) => ({
                                    ...now,
                                    [group.ticker]: open,
                                }))
                            }
                            onFull={() =>
                                setFull((now) => ({
                                    ...now,
                                    [group.ticker]: true,
                                }))
                            }
                            onChoose={choose}
                        />
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2 border-t border-slate-800 p-4 text-sm">
                    <div
                        className="min-w-0 flex-1 basis-full sm:basis-0"
                        aria-live="polite"
                    >
                        {error ? (
                            <p className="text-red-300">{t(error)}</p>
                        ) : null}
                        {chosen.length > 0 ? (
                            <>
                                <p className="text-slate-400">
                                    {t(
                                        chosen.length > 1
                                            ? 'Your bets:'
                                            : 'Your bet:',
                                    )}
                                </p>
                                <ul className="mt-1 max-h-32 space-y-1 overflow-y-auto">
                                    {chosen.map((bet) => (
                                        <li
                                            key={bet.ticker}
                                            className="flex items-center justify-between gap-2 text-slate-100"
                                        >
                                            <strong className="min-w-0">
                                                <ChosenBetText bet={bet} />
                                            </strong>
                                            <button
                                                type="button"
                                                disabled={saving}
                                                aria-label={`${t('Remove bet')}: ${bet.title ?? bet.ticker}`}
                                                title={t('Remove bet')}
                                                onClick={() =>
                                                    remove(bet.ticker)
                                                }
                                                className="shrink-0 rounded-md border border-slate-700 px-2 py-1 text-sm leading-none text-slate-400 hover:border-red-700 hover:text-red-300 disabled:opacity-50"
                                            >
                                                ✕
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <p className="text-slate-400">
                                {t('You have not chosen a bet yet.')}
                            </p>
                        )}
                    </div>
                    {url ? (
                        <a
                            href={url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={chip(true)}
                        >
                            {t('Open in Kalshi')} ↗
                        </a>
                    ) : null}
                </div>
            </aside>
        </>
    );
}

function Group({
    group,
    open,
    full,
    chosen,
    cheap,
    disabled,
    onToggle,
    onFull,
    onChoose,
}: {
    group: BetGroup;
    open: boolean;
    full: boolean;
    chosen: ChosenBet[];
    /** Fade the sides over MAX_PRICE. */
    cheap: boolean;
    disabled: boolean;
    onToggle: (open: boolean) => void;
    onFull: () => void;
    onChoose: (bet: Bet, side: BetSide) => void;
}) {
    const { t } = useT();
    const rows = full ? group.bets : group.bets.slice(0, ROWS);

    return (
        <section className="rounded-xl border border-slate-800 bg-slate-900/60">
            <button
                type="button"
                aria-expanded={open}
                onClick={() => onToggle(!open)}
                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm font-semibold text-slate-200"
            >
                <span>{t(group.title)}</span>
                <span className="text-xs font-normal text-slate-400">
                    {group.bets.length} {open ? '▾' : '▸'}
                </span>
            </button>
            {open ? (
                <ul className="border-t border-slate-800">
                    {rows.map((bet) => (
                        <li
                            key={bet.ticker}
                            className="flex items-center gap-2 border-b border-slate-800 px-3 py-1.5 text-sm text-slate-100 last:border-b-0"
                        >
                            <span className="min-w-0 flex-1" title={bet.title}>
                                {bet.label}
                            </span>
                            {(['yes', 'no'] as const).map((side) => {
                                const price = bet[side];
                                const active = chosen.some(
                                    (now) =>
                                        now.ticker === bet.ticker &&
                                        now.side === side,
                                );

                                return (
                                    <button
                                        key={side}
                                        type="button"
                                        aria-pressed={active}
                                        aria-label={`${bet.title}: ${t(side === 'yes' ? 'Yes' : 'No')}${price == null ? '' : ` ${cents(price)}, ${times(price)}`}`}
                                        disabled={disabled || price == null}
                                        onClick={() => onChoose(bet, side)}
                                        className={`w-24 shrink-0 rounded-md border px-2 py-1 text-center font-semibold disabled:cursor-not-allowed disabled:opacity-50 ${
                                            active
                                                ? 'border-emerald-500 bg-emerald-600 text-white'
                                                : side === 'yes'
                                                  ? 'border-emerald-700 text-emerald-300 hover:bg-emerald-950'
                                                  : 'border-red-700 text-red-300 hover:bg-red-950'
                                        } ${
                                            cheap &&
                                            !active &&
                                            price != null &&
                                            price > MAX_PRICE
                                                ? 'opacity-30'
                                                : ''
                                        }`}
                                    >
                                        {t(side === 'yes' ? 'Yes' : 'No')}{' '}
                                        {price == null ? '—' : cents(price)}
                                        {price != null ? (
                                            <span className="block text-xs font-normal">
                                                {times(price)}
                                            </span>
                                        ) : null}
                                    </button>
                                );
                            })}
                        </li>
                    ))}
                    {rows.length < group.bets.length ? (
                        <li className="px-3 py-2">
                            <button
                                type="button"
                                onClick={onFull}
                                className="text-sm font-semibold text-emerald-300"
                            >
                                {t('Show all')} ({group.bets.length})
                            </button>
                        </li>
                    ) : null}
                </ul>
            ) : null}
        </section>
    );
}
