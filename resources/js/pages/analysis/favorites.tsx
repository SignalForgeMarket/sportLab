// Favorites: the games any user starred on one day, in every league, as cards
// with the bet of each user; the rest of the game is behind "See details". Every user sees the same list; the star of this page adds
// or removes only the signed-in user's own favorite. Backed by
// GET /analysis/favorites/games (app/Analysis/Favorites.php).

import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { BetsDialog } from '@/components/analysis/bets-dialog';
import { FavoriteCard } from '@/components/analysis/favorite-card';
import { FavoriteDetails } from '@/components/analysis/favorite-details';
import { GameDialog } from '@/components/analysis/game-dialog';
import {
    DayPicker,
    LanguageSwitch,
    storeDay,
    storedDay,
} from '@/components/analysis/game-list';
import { shortDate, useT } from '@/components/analysis/i18n';
import type {
    ChosenBet,
    Day,
    FavoritesDay,
    Game,
} from '@/components/analysis/types';
import { HttpError, requestJson } from '@/lib/http';
import { analysis } from '@/routes';
import { games as favoriteGames } from '@/routes/analysis/favorites';
import betsRoute from '@/routes/analysis/bets';
import marksRoute from '@/routes/analysis/marks';

type Selected = { sport: string; category: string; espnId: string };

export default function FavoritesPage({ today }: { today: string }) {
    const { t, language } = useT();
    const { auth } = usePage().props;
    const [day, setDay] = useState(() => storedDay() ?? today);
    const [data, setData] = useState<FavoritesDay | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<Selected | null>(null);
    const [detailed, setDetailed] = useState<Selected | null>(null);
    const [betting, setBetting] = useState<Selected | null>(null);

    useEffect(() => {
        let live = true;
        requestJson<FavoritesDay>(favoriteGames.url({ query: { day } }))
            .then((body) => {
                if (live) {
                    setData(body);
                }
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
    }, [day]);

    const closePanel = useCallback(() => setSelected(null), []);
    const closeDetails = useCallback(() => setDetailed(null), []);
    const closeBets = useCallback(() => setBetting(null), []);

    const pickDay = (next: string) => {
        if (next && next !== day) {
            storeDay(next);
            setDay(next);
            setData(null);
            setError(null);
            closePanel();
            closeDetails();
            closeBets();
        }
    };

    const setStar = (
        sport: string,
        espnId: string,
        marked: boolean,
        bets: ChosenBet[],
    ) =>
        setData((current) =>
            current
                ? {
                      ...current,
                      leagues: current.leagues.map((league) =>
                          league.sport === sport
                              ? {
                                    ...league,
                                    games: league.games.map((g) =>
                                        g.espn_id === espnId
                                            ? star(g, marked, bets)
                                            : g,
                                    ),
                                }
                              : league,
                      ),
                  }
                : current,
        );

    const star = (game: Game, marked: boolean, bets: ChosenBet[]): Game => {
        const others = (game.favorited_by ?? []).filter(
            (fan) => fan.id !== auth.user.id,
        );

        return {
            ...game,
            marked,
            bets,
            favorited_by: marked
                ? [...others, { id: auth.user.id, name: auth.user.name, bets }]
                : others,
        };
    };

    const keyOf = (league: Day, game: Game): Selected => ({
        sport: league.sport,
        category: league.category,
        espnId: game.espn_id,
    });

    const openBets = (league: Day, game: Game) =>
        setBetting(keyOf(league, game));

    const find = (key: Selected | null) =>
        data?.leagues
            .find((league) => league.sport === key?.sport)
            ?.games.find((g) => g.espn_id === key?.espnId);

    const bettingGame = find(betting);
    const detailedGame = find(detailed);

    // A game that loses its last star stays on the page until the next read,
    // so a star removed by mistake can be put back.
    const toggle = (league: Day, game: Game) => {
        const marked = game.marked === true;
        const key = { sport: league.sport, espn_id: game.espn_id };
        setError(null);
        // The bets go away with the star.
        setStar(league.sport, game.espn_id, !marked, []);

        // A favorite is a game the user is going to bet on: choose the bet now.
        if (!marked && game.state !== 'post') {
            openBets(league, game);
        }

        requestJson(
            marked ? marksRoute.destroy.url() : marksRoute.store.url(),
            marked ? 'delete' : 'post',
            marked ? key : { ...key, day: league.date },
        ).catch(() => {
            setStar(league.sport, game.espn_id, marked, game.bets ?? []);
            closeBets();
            setError('Failed to save the favorite.');
        });
    };

    // Only one of the signed-in user's own bets: the others and the star stay.
    const removeBet = (league: Day, game: Game, ticker: string) => {
        const before = game.bets ?? [];
        setError(null);
        setStar(
            league.sport,
            game.espn_id,
            true,
            before.filter((bet) => bet.ticker !== ticker),
        );
        requestJson(betsRoute.destroy.url(), 'delete', {
            sport: league.sport,
            espn_id: game.espn_id,
            ticker,
        }).catch(() => {
            setStar(league.sport, game.espn_id, true, before);
            setError('Failed to save the bet.');
        });
    };

    return (
        <>
            <Head title={`${t('Favorites')} · ${t('Analysis Center')}`} />
            <div className="analysis-center flex min-w-0 flex-col gap-4 p-4 text-slate-100 sm:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-100">
                            {t('Favorites')}
                        </h1>
                        <p className="mt-1 text-sm text-slate-400">
                            {t(
                                'The games any user starred, in every league. Everyone sees this list; each user adds and removes only their own star.',
                            )}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-sm text-slate-300">
                        <DayPicker day={day} today={today} onPick={pickDay} />
                        <LanguageSwitch />
                    </div>
                </div>

                {data && data.days.length > 0 ? (
                    <div className="flex flex-wrap items-center gap-2 text-sm text-slate-400">
                        <span>{t('Days with favorites:')}</span>
                        {data.days.map((item) => (
                            <button
                                key={item.day}
                                type="button"
                                aria-pressed={item.day === day}
                                onClick={() => pickDay(item.day)}
                                className={`rounded-lg border px-2 py-1 ${
                                    item.day === day
                                        ? 'border-emerald-500 bg-emerald-600 font-semibold text-white'
                                        : 'border-slate-700 text-slate-300'
                                }`}
                            >
                                {shortDate(item.day, language)} · ★ {item.games}
                            </button>
                        ))}
                    </div>
                ) : null}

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
                {data && data.leagues.length === 0 && data.unavailable === 0 ? (
                    <p className="text-sm text-slate-400">
                        {t(
                            'Nobody has favorites on this day. Star a game (☆) on the page of its sport and everyone sees it here.',
                        )}
                    </p>
                ) : null}

                {data && data.leagues.length > 0 ? (
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,340px),1fr))] gap-4">
                        {data.leagues.flatMap((league) =>
                            league.games.map((g) => (
                                <FavoriteCard
                                    key={`${league.sport}:${g.espn_id}`}
                                    game={g}
                                    league={league.league}
                                    userId={auth.user.id}
                                    onDetails={() =>
                                        setDetailed(keyOf(league, g))
                                    }
                                    onToggle={() => toggle(league, g)}
                                    onBets={() => openBets(league, g)}
                                    onRemoveBet={(ticker) =>
                                        removeBet(league, g, ticker)
                                    }
                                />
                            )),
                        )}
                    </div>
                ) : null}

                {data && data.unavailable > 0 ? (
                    <p className="text-sm text-amber-300">
                        {t(
                            'Favorites that ESPN does not show on this day right now:',
                        )}{' '}
                        {data.unavailable}
                    </p>
                ) : null}

                {betting && bettingGame ? (
                    <BetsDialog
                        key={`bets:${betting.sport}:${betting.espnId}`}
                        sport={betting.sport}
                        day={day}
                        game={bettingGame}
                        chosen={bettingGame.bets ?? []}
                        onChange={(bets) =>
                            setStar(betting.sport, betting.espnId, true, bets)
                        }
                        onClose={closeBets}
                    />
                ) : null}
                {detailed && detailedGame ? (
                    <FavoriteDetails
                        game={detailedGame}
                        soccer={detailed.category === 'soccer'}
                        userId={auth.user.id}
                        onAnalyze={() => {
                            setSelected(detailed);
                            closeDetails();
                        }}
                        onClose={closeDetails}
                    />
                ) : null}
                {selected ? (
                    <GameDialog
                        key={`${selected.sport}:${selected.espnId}`}
                        sport={selected.sport}
                        category={selected.category}
                        day={day}
                        espnId={selected.espnId}
                        onClose={closePanel}
                    />
                ) : null}
            </div>
        </>
    );
}

FavoritesPage.layout = {
    breadcrumbs: [
        {
            title: 'Analysis Center',
            href: analysis(),
        },
    ],
};
