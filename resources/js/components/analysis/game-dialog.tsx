// The Analyze panel: reads GET /analysis/games/{espnId} and shows the detail of
// one game over the page. Give it the game id as its key, so another game
// starts from a fresh state.

import { useEffect, useState } from 'react';
import { requestJson } from '@/lib/http';
import { show as showRoute } from '@/routes/analysis';
import { DetailPanel } from './detail-panel';
import { useT } from './i18n';
import type { Detail } from './types';

export function GameDialog({
    sport,
    category,
    day,
    espnId,
    onClose,
}: {
    sport: string;
    category: string;
    day: string;
    espnId: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const [detail, setDetail] = useState<Detail | null>(null);
    const [detailError, setDetailError] = useState<string | null>(null);

    useEffect(() => {
        let live = true;
        requestJson<Detail>(showRoute.url(espnId, { query: { sport, day } }))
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
    }, [espnId, sport, day]);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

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
                        onClick={onClose}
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
    );
}
