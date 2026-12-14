// The pieces the sport pages and the Favorites page share: the day picker, the
// language switch, and the list of games.

import type { ReactNode } from 'react';
import type { Language } from '@/hooks/use-language';
import { useLanguage } from '@/hooks/use-language';
import { ChosenBetText } from './bets-dialog';
import { kickoffText, shiftDay, shortDate, useT } from './i18n';
import { COLS, TeamRow, WeatherChip, unevenStakes } from './parts';
import type { Game } from './types';

// The day picked in this browser tab (session storage), so moving between
// pages keeps it.
const DAY_KEY = 'analysis_day';

export function storedDay(): string | null {
    const value = window.sessionStorage.getItem(DAY_KEY);

    return value && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null;
}

export function storeDay(day: string): void {
    window.sessionStorage.setItem(DAY_KEY, day);
}

export function LanguageSwitch() {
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

export function DayPicker({
    day,
    today,
    onPick,
}: {
    day: string;
    today: string;
    onPick: (day: string) => void;
}) {
    const { t, language } = useT();

    return (
        <>
            <button
                type="button"
                aria-label={t('Previous day')}
                onClick={() => onPick(shiftDay(day, -1))}
                className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1"
            >
                ‹
            </button>
            <input
                type="date"
                aria-label={t('Day')}
                value={day}
                onChange={(event) => onPick(event.target.value)}
                className="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-slate-100"
            />
            <button
                type="button"
                aria-label={t('Next day')}
                onClick={() => onPick(shiftDay(day, 1))}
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
                        onClick={() => onPick(value)}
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
        </>
    );
}

/** The column titles over the game cards. */
export function GameTable({
    soccer,
    children,
}: {
    soccer: boolean;
    children: ReactNode;
}) {
    const { t } = useT();

    return (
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
                {children}
            </div>
        </div>
    );
}

/** One game: when and where, the actions, and a row for each team. */
export function GameCard({
    game: g,
    selected,
    marked,
    onAnalyze,
    onToggle,
    onBets,
}: {
    game: Game;
    selected: boolean;
    marked: boolean;
    onAnalyze: () => void;
    onToggle: () => void;
    onBets: () => void;
}) {
    const { t, language } = useT();
    const uneven = unevenStakes(g);

    return (
        <div
            className={`mb-2 overflow-hidden rounded-xl bg-slate-900/60 ${
                selected
                    ? 'border-2 border-emerald-500'
                    : 'border border-slate-800'
            }`}
        >
            <div className="flex flex-wrap items-center gap-2 bg-slate-950/60 px-4 py-1.5 text-xs text-slate-400">
                <span>{kickoffText(g, language)}</span>
                {g.broadcast ? <span>· {g.broadcast}</span> : null}
                {g.venue ? <span>· {g.venue}</span> : null}
                <WeatherChip weather={g.weather} />
                {uneven ? (
                    <span className="rounded-md bg-red-950/50 px-2 py-0.5 font-semibold text-red-300">
                        ⚠ {t('Uneven stakes:')} {uneven.abbr}{' '}
                        {t('needs it more')}
                    </span>
                ) : null}
                <span className="ml-auto flex items-center gap-2">
                    <button
                        type="button"
                        onClick={() => onAnalyze()}
                        className="rounded-md border border-emerald-700 bg-emerald-600 px-2 py-0.5 font-semibold text-white hover:bg-emerald-500"
                    >
                        {t('Analyze')}
                    </button>
                    <button
                        type="button"
                        aria-pressed={marked}
                        onClick={() => onToggle()}
                        className={`rounded-md border px-2 py-0.5 ${
                            marked
                                ? 'border-emerald-700 bg-emerald-950/50 text-emerald-300'
                                : 'border-slate-700 text-slate-300'
                        }`}
                    >
                        {t(marked ? '★ Favorite' : '☆ Favorite')}
                    </button>
                    {marked ? (
                        <button
                            type="button"
                            onClick={() => onBets()}
                            className="rounded-md border border-amber-400 px-2 py-0.5 font-semibold text-amber-300"
                        >
                            {t(g.bet ? 'Change bet' : 'Choose bet')}
                        </button>
                    ) : null}
                </span>
            </div>
            {marked && g.bet && !g.favorited_by ? (
                <div className="border-b border-slate-800 px-4 py-1.5 text-xs text-slate-400">
                    {t('Your bet:')}{' '}
                    <span className="font-medium text-amber-300">
                        <ChosenBetText bet={g.bet} />
                    </span>
                </div>
            ) : null}
            {g.favorited_by?.length ? (
                <div className="flex flex-wrap items-center gap-1.5 border-b border-slate-800 px-4 py-1.5 text-xs text-slate-400">
                    <span>★ {t('Favorite of')}</span>
                    {g.favorited_by.map((fan) => (
                        <span
                            key={fan.id}
                            className="rounded-md bg-amber-950/50 px-2 py-0.5 font-medium text-amber-300"
                        >
                            {fan.name}
                            {fan.bet ? (
                                <>
                                    {' → '}
                                    <ChosenBetText bet={fan.bet} />
                                </>
                            ) : null}
                        </span>
                    ))}
                </div>
            ) : null}
            <TeamRow team={g.away} opponent={g.home} />
            <div className="border-t border-slate-800" />
            <TeamRow team={g.home} opponent={g.away} />
        </div>
    );
}
