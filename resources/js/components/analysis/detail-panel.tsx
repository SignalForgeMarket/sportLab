import { useState } from 'react';
import {
    kickoffText,
    letter,
    num,
    positionLabel,
    shortDate,
    useT,
} from './i18n';
import {
    Card,
    Condition,
    ImportanceBadge,
    Rank,
    Role,
    STAKES_TONE,
    StakesBar,
    StatusBadge,
    Streak,
    UnitRank,
    WEATHER_TONE,
    stakesLabel,
    stakesReason,
    unevenStakes,
} from './parts';
import type {
    Detail,
    Injury,
    PeriodLine,
    RecentGame,
    Regular,
    Team,
} from './types';

type ScopeKey = 'season' | 'last_ten' | 'last_five' | 'condition';

const QUARTER_LABELS = [
    '1st quarter',
    '2nd quarter',
    '3rd quarter',
    '4th quarter',
];
const HOCKEY_LABELS = ['1st period', '2nd period', '3rd period'];

type Row = {
    label: string;
    values: (line: PeriodLine) => [number | null, number | null];
    strong?: boolean;
};

/** The rows of the period tables: each period, each half, the full game. */
function scoringRows(periods: number): Row[] {
    // Two halves (college basketball, soccer): the half rows show them.
    const periodLabels =
        periods === 3 ? HOCKEY_LABELS : periods === 4 ? QUARTER_LABELS : [];
    return [
        ...periodLabels.map((label, index): Row => ({
            label,
            values: (l) => [
                l.quarters_for[index] ?? null,
                l.quarters_against[index] ?? null,
            ],
        })),
        ...(periods % 2 === 0
            ? [
                  {
                      label: 'First half',
                      values: (
                          l: PeriodLine,
                      ): [number | null, number | null] => [
                          l.first_half_for,
                          l.first_half_against,
                      ],
                  },
                  {
                      label: 'Second half',
                      values: (
                          l: PeriodLine,
                      ): [number | null, number | null] => [
                          l.second_half_for,
                          l.second_half_against,
                      ],
                  },
              ]
            : []),
        {
            label: 'Full game',
            values: (l) => [l.game_for, l.game_against],
            strong: true,
        },
    ];
}

/**
 * What the two teams are expected to score together in each period: each
 * team's side is the mean of what it scores and what the other allows.
 */
function TotalsTable({ detail, scope }: { detail: Detail; scope: ScopeKey }) {
    const { t } = useT();
    const away = detail.away_scoring[scope];
    const home = detail.home_scoring[scope];
    const g = detail.game;
    const mean = (a: number | null, b: number | null) =>
        a != null && b != null ? (a + b) / 2 : null;
    const fixed = (value: number | null) =>
        value != null ? value.toFixed(1) : '—';

    return (
        <table className="w-full text-sm tabular-nums">
            <thead>
                <tr className="text-xs text-slate-500">
                    <th className="py-1 text-left font-medium" />
                    <th className="py-1 font-medium text-orange-300">
                        {g.away.abbr}
                    </th>
                    <th className="py-1 font-medium text-indigo-300">
                        {g.home.abbr}
                    </th>
                    <th className="border-l border-slate-800 py-1 font-medium text-slate-300">
                        {t('Both teams')}
                    </th>
                </tr>
            </thead>
            <tbody>
                {scoringRows(detail.periods).map((row) => {
                    const [af, aa] = row.values(away);
                    const [hf, ha] = row.values(home);
                    const awayPart = mean(af, ha);
                    const homePart = mean(hf, aa);
                    const total =
                        awayPart != null && homePart != null
                            ? awayPart + homePart
                            : null;

                    return (
                        <tr
                            key={row.label}
                            className={`border-t border-slate-800 text-center ${row.strong ? 'font-semibold' : ''}`}
                        >
                            <td className="py-1.5 text-left text-slate-300">
                                {t(row.label)}
                            </td>
                            <td className="text-slate-400">
                                {fixed(awayPart)}
                            </td>
                            <td className="text-slate-400">
                                {fixed(homePart)}
                            </td>
                            <td className="border-l border-slate-800 text-base font-semibold text-slate-100">
                                {fixed(total)}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

function ScoringTable({ detail, scope }: { detail: Detail; scope: ScopeKey }) {
    const { t } = useT();
    const away = detail.away_scoring[scope];
    const home = detail.home_scoring[scope];
    const g = detail.game;
    const rows = scoringRows(detail.periods);
    const cell = (mine: number | null, theirs: number | null, low = false) =>
        mine != null && theirs != null && (low ? mine < theirs : mine > theirs)
            ? 'text-emerald-400 font-semibold'
            : 'text-slate-200';

    return (
        <table className="w-full text-sm tabular-nums">
            <thead>
                <tr className="text-xs text-slate-500">
                    <th className="py-1 text-left font-medium" />
                    <th className="py-1 font-medium text-orange-300">
                        {g.away.abbr} {t('scores')}
                    </th>
                    <th className="py-1 font-medium text-orange-300">
                        {g.away.abbr} {t('allows')}
                    </th>
                    <th className="border-l border-slate-800 py-1 font-medium text-indigo-300">
                        {g.home.abbr} {t('scores')}
                    </th>
                    <th className="py-1 font-medium text-indigo-300">
                        {g.home.abbr} {t('allows')}
                    </th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => {
                    const [af, aa] = row.values(away);
                    const [hf, ha] = row.values(home);

                    return (
                        <tr
                            key={row.label}
                            className={`border-t border-slate-800 text-center ${row.strong ? 'font-semibold' : ''}`}
                        >
                            <td className="py-1.5 text-left text-slate-300">
                                {t(row.label)}
                            </td>
                            <td className={cell(af, hf)}>{num(af)}</td>
                            <td className={cell(aa, ha, true)}>{num(aa)}</td>
                            <td
                                className={`border-l border-slate-800 ${cell(hf, af)}`}
                            >
                                {num(hf)}
                            </td>
                            <td className={cell(ha, aa, true)}>{num(ha)}</td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

function InjuryRow({ row, category }: { row: Injury; category: string }) {
    const { t, language } = useT();
    const position = positionLabel(row, language, category);

    return (
        <li className="py-2">
            <div className="min-w-0 space-y-0.5">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 truncate text-sm font-medium text-slate-100">
                        {row.name}
                    </div>
                    <div className="flex shrink-0 gap-1">
                        <ImportanceBadge value={row.importance} />
                        <StatusBadge injury={row} />
                    </div>
                </div>
                <div className="text-xs">
                    {category === 'football' &&
                    row.position.toUpperCase() === 'QB' ? (
                        <span className="rounded bg-amber-950/60 px-1.5 py-0.5 font-semibold text-amber-300">
                            ★ {position} (QB)
                        </span>
                    ) : (
                        <span className="font-medium text-slate-300">
                            {position}
                            {row.position ? ` (${row.position})` : ''}
                        </span>
                    )}{' '}
                    <Role injury={row} />
                </div>
                {row.starts != null ? (
                    <div className="text-xs text-slate-400">
                        {t('Starts in the last 5:')} {row.starts}
                    </div>
                ) : null}
                {row.tracked === true ? (
                    <div className="text-xs text-slate-400">
                        {t('Last game played:')}{' '}
                        {shortDate(row.last_played, language)}
                        {row.games_missed ? (
                            <>
                                {' · '}
                                {t('Games missed:')} {row.games_missed}
                                {row.record_without ? (
                                    <>
                                        {' · '}
                                        {t('Team record without him:')}{' '}
                                        <span className="font-semibold text-slate-200">
                                            {row.record_without}
                                        </span>
                                    </>
                                ) : null}
                            </>
                        ) : (
                            <>
                                {' · '}
                                {t('He played the last game.')}
                            </>
                        )}
                    </div>
                ) : row.tracked === false ? (
                    <div className="text-xs text-slate-500">
                        {t(
                            'No box-score line this season, so we cannot tell when the absence started.',
                        )}
                    </div>
                ) : null}
                {row.report_date || row.return_date || row.injury_type ? (
                    <div className="text-xs text-slate-500">
                        {t('Reported:')} {shortDate(row.report_date, language)}
                        {row.return_date ? (
                            <>
                                {' · '}
                                {t('Expected back:')}{' '}
                                {shortDate(row.return_date, language)}
                            </>
                        ) : null}
                        {row.injury_type ? ` · ${row.injury_type}` : ''}
                    </div>
                ) : null}
            </div>
        </li>
    );
}

function RegularsList({
    rows,
    category,
}: {
    rows: Regular[];
    category: string;
}) {
    const { t, language } = useT();

    if (rows.length === 0) {
        return (
            <p className="py-1 text-sm text-slate-500">
                {t('No regular starters found in the box scores.')}
            </p>
        );
    }

    return (
        <>
            <p className="mb-1 text-xs text-slate-400">
                {t(
                    'The lineup is not published yet. These are the regular starters:',
                )}
            </p>
            <ul className="divide-y divide-slate-800">
                {rows.map((row) => (
                    <li
                        key={row.athlete_id}
                        className="flex items-center justify-between gap-2 py-1.5 text-sm"
                    >
                        <span className="min-w-0 truncate text-slate-100">
                            {row.name}{' '}
                            <span className="text-xs text-slate-500">
                                {positionLabel(row, language, category)}
                            </span>
                        </span>
                        <span className="shrink-0 text-xs text-slate-400 tabular-nums">
                            {row.starts}/{row.games}
                        </span>
                    </li>
                ))}
            </ul>
        </>
    );
}

function RecentList({ team, rows }: { team: Team; rows: RecentGame[] }) {
    const { t, language } = useT();

    return (
        <div>
            <div className="mb-1 flex items-center gap-2 text-sm font-semibold text-slate-200">
                <Condition home={team.home} />
                {team.name}
            </div>
            {rows.length === 0 ? (
                <p className="py-1 text-sm text-slate-500">
                    {t('No games in the seasons we read.')}
                </p>
            ) : (
                <ul className="divide-y divide-slate-800 text-sm tabular-nums">
                    {rows.map((r) => (
                        <li
                            key={`${r.date}-${r.opponent_abbr}`}
                            className="grid grid-cols-[90px_minmax(0,1fr)_auto_auto] items-center gap-2 py-1.5"
                        >
                            <span className="text-slate-400">{r.date}</span>
                            <span className="truncate text-slate-200">
                                <span className="text-slate-500">
                                    {r.home ? t('vs') : '@'}
                                </span>{' '}
                                {r.opponent_abbr}
                            </span>
                            <span className="text-slate-200">
                                {r.own} – {r.opp}
                            </span>
                            <span
                                className={`inline-flex h-6 w-6 items-center justify-center rounded-md text-xs font-semibold ${
                                    r.result === 'W'
                                        ? 'bg-emerald-950/60 text-emerald-300'
                                        : r.result === 'L'
                                          ? 'bg-red-950/60 text-red-300'
                                          : 'bg-slate-800 text-slate-300'
                                }`}
                            >
                                {letter(r.result, language)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

export function DetailPanel({
    detail,
    category,
}: {
    detail: Detail;
    category: string;
}) {
    const { t, language } = useT();
    const g = detail.game;
    const soccer = category === 'soccer';
    const [scope, setScope] = useState<ScopeKey>('season');
    const h2h = detail.head_to_head;
    const uneven = unevenStakes(g);
    const restLine =
        g.away.rest_days != null && g.home.rest_days != null
            ? g.away.rest_days - g.home.rest_days
            : null;

    const injuryList = (
        team: Team,
        rows: Injury[],
        regulars: Regular[] | null,
    ) => (
        <div>
            <div className="mb-1 flex items-center gap-2 text-sm font-semibold text-slate-200">
                <Condition home={team.home} />
                {team.name}
            </div>
            {soccer && team.lineup_published === false ? (
                <RegularsList rows={regulars ?? []} category={category} />
            ) : rows.length === 0 ? (
                <p className="py-1 text-sm text-slate-500">
                    {t(
                        soccer
                            ? 'No regular is missing from the lineup.'
                            : 'No injuries listed.',
                    )}
                </p>
            ) : (
                <ul className="divide-y divide-slate-800">
                    {rows.map((row) => (
                        <InjuryRow
                            key={`${row.athlete_id}-${row.name}-${row.status}`}
                            row={row}
                            category={category}
                        />
                    ))}
                </ul>
            )}
        </div>
    );

    return (
        <div className="flex flex-col gap-3">
            <p className="text-xs text-slate-500">
                {kickoffText(g, language)}
                {g.venue ? ` · ${g.venue}` : ''}
                {g.broadcast ? ` · ${g.broadcast}` : ''}
            </p>
            <div className="grid grid-cols-[1fr_auto_1fr] items-start gap-2 rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-center">
                {[g.away, g.home].map((team, index) => (
                    <div key={team.id} className={index === 1 ? 'order-3' : ''}>
                        <Condition home={team.home} />
                        <div className="mt-1.5 text-lg font-semibold text-slate-100">
                            {team.name}
                        </div>
                        <div className="mt-1 flex flex-wrap items-center justify-center gap-1.5 text-xs text-slate-400">
                            {team.record || '—'} <Streak team={team} />
                        </div>
                        <div className="mt-1 text-xs text-slate-400">
                            {t('Elo rank')} <Rank team={team} />
                        </div>
                        {team.unit_teams != null ? (
                            <div className="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-xs text-slate-400">
                                <span>
                                    {t('Attack')}{' '}
                                    <UnitRank
                                        rank={team.offense_rank}
                                        teams={team.unit_teams}
                                        unit="offense"
                                    />
                                </span>
                                <span>
                                    {t('Defense')}{' '}
                                    <UnitRank
                                        rank={team.defense_rank}
                                        teams={team.unit_teams}
                                        unit="defense"
                                    />
                                </span>
                                <span className="text-slate-500">
                                    {t('of')} {team.unit_teams}
                                </span>
                            </div>
                        ) : null}
                    </div>
                ))}
                <div className="order-2 pt-6 text-slate-500">@</div>
            </div>

            <div className="grid items-start gap-3 lg:grid-cols-2 xl:grid-cols-3">
                <div className="flex flex-col gap-3">
                    <Card title={t('What is at stake')}>
                        <div className="grid gap-3">
                            {[g.away, g.home].map((team) => (
                                <div
                                    key={team.id}
                                    className="rounded-lg border border-slate-800 bg-slate-950/60 p-3"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-sm font-semibold text-slate-100">
                                            {team.abbr}
                                        </span>
                                        {team.stakes ? (
                                            <span
                                                className={`rounded-md px-2 py-0.5 text-xs font-semibold ${STAKES_TONE[team.stakes.level]}`}
                                            >
                                                {stakesLabel(
                                                    team.stakes.level,
                                                    t,
                                                )}
                                            </span>
                                        ) : null}
                                    </div>
                                    {team.stakes ? (
                                        <>
                                            <div className="mt-1 text-xs text-slate-300">
                                                {stakesReason(
                                                    team.stakes.reason,
                                                    t,
                                                )}
                                            </div>
                                            <div className="mt-0.5 text-[11px] text-slate-500">
                                                {team.stakes.group ?? ''}
                                                {team.stakes.seed != null
                                                    ? ` · #${team.stakes.seed}`
                                                    : ''}
                                                {team.stakes.games_left != null
                                                    ? ` · ${t('games left:')} ${team.stakes.games_left}`
                                                    : ''}
                                            </div>
                                            <StakesBar stakes={team.stakes} />
                                        </>
                                    ) : (
                                        <p className="mt-1 text-xs text-slate-500">
                                            {t('No standings for this team.')}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                        {uneven ? (
                            <p className="mt-2 rounded-md bg-red-950/50 px-2 py-1 text-xs text-red-300">
                                ⚠ {uneven.abbr}{' '}
                                {t('needs this game more than its opponent.')}
                            </p>
                        ) : null}
                    </Card>
                    <Card title={t('Days since the last game')}>
                        <div className="grid grid-cols-2 gap-2">
                            {[g.away, g.home].map((team) => (
                                <div
                                    key={team.id}
                                    className="rounded-lg border border-slate-800 bg-slate-950/60 p-3 text-center"
                                >
                                    <div className="text-2xl font-bold text-slate-100 tabular-nums">
                                        {team.rest_days ?? '—'}
                                    </div>
                                    <div className="text-xs text-slate-500">
                                        {team.abbr} · {t('last game')}{' '}
                                        {team.last_game ?? '—'}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <p className="mt-2 text-xs text-slate-400">
                            {restLine == null
                                ? '—'
                                : restLine === 0
                                  ? t('Same rest for both teams.')
                                  : `${restLine > 0 ? g.away.abbr : g.home.abbr} ${t('has more rest, in days:')} ${Math.abs(restLine)}`}
                        </p>
                    </Card>
                    {soccer ? null : (
                        <Card title={t('Weather')}>
                            {!g.weather ||
                            (!g.weather.indoor && !g.weather.impact) ? (
                                <p className="text-sm text-slate-500">
                                    {t('No forecast yet.')}
                                </p>
                            ) : g.weather.indoor ? (
                                <p className="text-sm text-slate-300">
                                    {t(
                                        'Played indoors: the weather does not affect this game.',
                                    )}
                                </p>
                            ) : (
                                <>
                                    <div className="grid grid-cols-3 gap-2 text-center">
                                        <div className="rounded-lg border border-slate-800 bg-slate-950/60 p-2">
                                            <div className="text-lg font-bold text-slate-100 tabular-nums">
                                                {g.weather.temperature_f != null
                                                    ? `${g.weather.temperature_f}°F`
                                                    : '—'}
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                {g.weather.temperature_f != null
                                                    ? `${Math.round(((g.weather.temperature_f - 32) * 5) / 9)}°C · `
                                                    : ''}
                                                {t('Temperature')}
                                            </div>
                                        </div>
                                        <div className="rounded-lg border border-slate-800 bg-slate-950/60 p-2">
                                            <div className="text-lg font-bold text-slate-100 tabular-nums">
                                                {g.weather.gust_mph != null
                                                    ? `${g.weather.gust_mph} mph`
                                                    : '—'}
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                {g.weather.gust_mph != null
                                                    ? `${Math.round(g.weather.gust_mph * 1.609)} km/h · `
                                                    : ''}
                                                {t('Wind gusts')}
                                            </div>
                                        </div>
                                        <div className="rounded-lg border border-slate-800 bg-slate-950/60 p-2">
                                            <div className="text-lg font-bold text-slate-100 tabular-nums">
                                                {g.weather.precipitation_pct !=
                                                null
                                                    ? `${g.weather.precipitation_pct}%`
                                                    : '—'}
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                {t('Chance of rain')}
                                            </div>
                                        </div>
                                    </div>
                                    <p
                                        className={`mt-2 rounded-md px-2 py-1 text-xs ${WEATHER_TONE[g.weather.impact ?? 'low']}`}
                                    >
                                        {t(
                                            g.weather.impact === 'high'
                                                ? 'High impact: strong wind, likely rain, or deep cold can cut the scoring and the passing game.'
                                                : g.weather.impact === 'medium'
                                                  ? 'Medium impact: watch the wind and the rain.'
                                                  : 'Low impact: good conditions to score.',
                                        )}
                                    </p>
                                </>
                            )}
                        </Card>
                    )}
                    <Card title={t('Last 5 games')}>
                        <p className="mb-3 text-xs text-slate-500">
                            {t(
                                'Against any opponent, this season and the one before.',
                            )}
                        </p>
                        <div className="flex flex-col gap-3">
                            <RecentList
                                team={g.away}
                                rows={detail.away_recent}
                            />
                            <RecentList
                                team={g.home}
                                rows={detail.home_recent}
                            />
                        </div>
                    </Card>
                    <Card title={t('Earlier meetings')}>
                        <p className="mb-2 text-sm text-slate-200">
                            {g.away.abbr} {h2h.away_wins} – {h2h.home_wins}{' '}
                            {g.home.abbr}
                            {h2h.ties
                                ? ` · ${t(soccer ? 'Draws:' : 'Ties:')} ${h2h.ties}`
                                : ''}
                            <span className="text-xs text-slate-500">
                                {' · '}
                                {t('Seasons read:')} {h2h.seasons}
                            </span>
                        </p>
                        {h2h.meetings.length === 0 ? (
                            <p className="text-sm text-slate-500">
                                {t('No meetings in the seasons we read.')}
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-800 text-sm tabular-nums">
                                {h2h.meetings.map((m) => (
                                    <li
                                        key={`${m.date}-${m.home_abbr}`}
                                        className="grid grid-cols-[90px_70px_minmax(0,1fr)_auto] items-center gap-2 py-1.5"
                                    >
                                        <span className="text-slate-400">
                                            {m.date}
                                        </span>
                                        <span className="text-slate-500">
                                            {t('at')} {m.home_abbr}
                                        </span>
                                        <span className="text-slate-200">
                                            {m.away_abbr} {m.away_score} –{' '}
                                            {m.home_score} {m.home_abbr}
                                        </span>
                                        <span
                                            className={`rounded-md px-2 py-0.5 text-xs whitespace-nowrap ${
                                                m.winner_abbr == null
                                                    ? 'bg-slate-800 text-slate-300'
                                                    : m.winner_abbr ===
                                                        g.away.abbr
                                                      ? 'bg-orange-950/50 text-orange-300'
                                                      : 'bg-indigo-950/50 text-indigo-300'
                                            }`}
                                        >
                                            {m.winner_abbr == null
                                                ? t(soccer ? 'Draw' : 'Tie')
                                                : `${t('Won')} ${m.winner_abbr}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
                <div className="flex flex-col gap-3">
                    <Card
                        title={t(soccer ? 'Missing regulars' : 'Main injuries')}
                    >
                        {soccer ? (
                            <p className="mb-3 text-xs text-slate-500">
                                {t(
                                    'ESPN publishes no soccer injury report. A regular starter (3 or more starts in the last 5 games) who is not in the published starting lineup shows here.',
                                )}
                            </p>
                        ) : null}
                        <div className="flex flex-col gap-3">
                            {injuryList(
                                g.away,
                                detail.away_injuries,
                                detail.away_regulars,
                            )}
                            {injuryList(
                                g.home,
                                detail.home_injuries,
                                detail.home_regulars,
                            )}
                        </div>
                    </Card>
                </div>
                <div className="flex flex-col gap-3 lg:col-span-2 xl:col-span-1">
                    <Card
                        title={t(
                            soccer
                                ? 'Average goals per half'
                                : 'Average points per period',
                        )}
                    >
                        <div className="mb-2 flex gap-1">
                            {(
                                [
                                    ['season', 'Season'],
                                    ['last_ten', 'Last 10'],
                                    ['last_five', 'Last 5'],
                                    ['condition', 'Today’s condition'],
                                ] as [ScopeKey, string][]
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={scope === key}
                                    onClick={() => setScope(key)}
                                    className={`rounded-md border px-2 py-1 text-xs ${
                                        scope === key
                                            ? 'border-slate-600 bg-slate-800 text-slate-100'
                                            : 'border-slate-800 text-slate-400'
                                    }`}
                                >
                                    {t(label)}
                                </button>
                            ))}
                        </div>
                        <ScoringTable detail={detail} scope={scope} />
                        <p className="mt-2 text-xs text-slate-500">
                            {t('Green: the better team in that period.')}{' '}
                            {t('Games counted:')}{' '}
                            {detail.away_scoring[scope].games} /{' '}
                            {detail.home_scoring[scope].games}
                        </p>
                    </Card>
                    <Card
                        title={t(
                            soccer
                                ? 'Expected goals between both teams'
                                : 'Expected points between both teams',
                        )}
                    >
                        <TotalsTable detail={detail} scope={scope} />
                        <p className="mt-2 text-xs text-slate-500">
                            {t(
                                'Each team: the mean of what it scores and what the other allows. Uses the range picked above.',
                            )}
                        </p>
                    </Card>
                </div>
            </div>
        </div>
    );
}
