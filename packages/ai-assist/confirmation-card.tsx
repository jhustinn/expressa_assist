import { useState } from 'react';
import type { AiToolConfirmationAction } from './types';

export interface AiToolConfirmationCardProps {
    action: AiToolConfirmationAction;
    onConfirm: (actionId: number | string) => Promise<void> | void;
    onReject: (actionId: number | string) => Promise<void> | void;
}

const RISK_BADGE: Record<'low' | 'medium' | 'high', { label: string; cls: string }> = {
    low: {
        label: 'Risiko Rendah',
        cls: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    },
    medium: {
        label: 'Risiko Sedang',
        cls: 'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400',
    },
    high: {
        label: 'Risiko Tinggi',
        cls: 'border-destructive/40 bg-destructive/10 text-destructive',
    },
};

export function AiToolConfirmationCard({
    action,
    onConfirm,
    onReject,
}: AiToolConfirmationCardProps) {
    const [busy, setBusy] = useState<'confirm' | 'reject' | null>(null);
    const status = action.status ?? 'pending';
    const isPending = status === 'pending';
    const risk = RISK_BADGE[action.riskLevel ?? 'medium'];

    const handleAction = async (mode: 'confirm' | 'reject') => {
        if (!isPending || busy !== null) return;
        setBusy(mode);
        try {
            if (mode === 'confirm') {
                await onConfirm(action.actionId);
            } else {
                await onReject(action.actionId);
            }
        } finally {
            setBusy(null);
        }
    };

    return (
        <div className="rounded-xl border border-border bg-card p-3.5 text-card-foreground shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border/60 pb-2.5">
                <div className="min-w-0">
                    <div className="text-xs font-semibold text-foreground">
                        {action.title}
                    </div>
                    {action.summary && (
                        <p className="mt-0.5 text-[11px] text-muted-foreground">
                            {action.summary}
                        </p>
                    )}
                </div>
                <div className="flex shrink-0 items-center gap-1.5">
                    <span
                        className={`rounded-full border px-2 py-0.5 text-[10px] font-medium ${risk.cls}`}
                    >
                        {risk.label}
                    </span>
                    <span className="rounded-full border border-border bg-muted/50 px-2 py-0.5 text-[10px] font-medium text-muted-foreground tabular-nums">
                        {action.affectedCount} terdampak
                    </span>
                </div>
            </div>

            {action.beforeAfterRows.length > 0 && (
                <div className="mt-2.5 overflow-hidden rounded-lg border border-border/60">
                    <table className="w-full border-collapse text-left text-[11px]">
                        <thead>
                            <tr className="border-b border-border/60 bg-muted/50 text-[10px] font-semibold tracking-wide text-muted-foreground uppercase">
                                <th className="px-2.5 py-1.5">Field</th>
                                <th className="px-2.5 py-1.5">Sebelum</th>
                                <th className="px-2.5 py-1.5">Sesudah</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {action.beforeAfterRows.map((row, idx) => (
                                <tr key={idx} className="even:bg-muted/20">
                                    <td className="px-2.5 py-1.5 font-medium text-muted-foreground">
                                        {row.label}
                                    </td>
                                    <td className="px-2.5 py-1.5 text-muted-foreground">
                                        {row.before ?? '-'}
                                    </td>
                                    <td className="px-2.5 py-1.5 font-medium text-foreground">
                                        {row.after}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <div className="mt-3 flex items-center justify-between gap-2">
                <span className="text-[11px] font-medium text-muted-foreground">
                    {status === 'confirmed'
                        ? 'Disetujui & dieksekusi'
                        : status === 'rejected'
                          ? 'Ditolak oleh pengguna'
                          : status === 'expired'
                            ? 'Kedaluwarsa (melebihi 15 menit)'
                            : 'Menunggu konfirmasi'}
                </span>

                {isPending && (
                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            disabled={busy !== null}
                            onClick={() => void handleAction('reject')}
                            className="rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-medium text-foreground transition hover:bg-muted disabled:opacity-50"
                        >
                            {busy === 'reject' ? 'Menolak...' : 'Tolak'}
                        </button>
                        <button
                            type="button"
                            disabled={busy !== null}
                            onClick={() => void handleAction('confirm')}
                            className="rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                        >
                            {busy === 'confirm' ? 'Memproses...' : 'Setujui'}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
