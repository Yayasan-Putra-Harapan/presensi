import { Card, CardContent } from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import type { KuotaCuti } from '@/types';

/** "Cuti tahunan: jatah 12 · terpakai 3 · menunggu 1 · sisa 8" (PLAN 5.6). */
export default function KartuKuota({
    kuota,
    ringkas = false,
}: {
    kuota: KuotaCuti;
    ringkas?: boolean;
}) {
    return (
        <Card className={cn('gap-2 py-4', ringkas && 'py-3')}>
            <CardContent className="space-y-1 px-4">
                <div className="flex items-baseline justify-between gap-2">
                    <span className="text-sm font-medium">{kuota.nama}</span>
                    <span className="text-xs text-muted-foreground">
                        periode {kuota.periode_label}
                    </span>
                </div>
                {kuota.berhak ? (
                    <>
                        <div
                            className={cn(
                                'text-2xl font-semibold tabular-nums',
                                kuota.sisa <= 0 &&
                                    'text-red-600 dark:text-red-400',
                            )}
                        >
                            {kuota.sisa}{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                hari tersisa
                            </span>
                        </div>
                        <p className="text-xs text-muted-foreground tabular-nums">
                            jatah {kuota.jatah}
                            {kuota.penyesuaian !== 0 &&
                                ` (termasuk penyesuaian ${kuota.penyesuaian > 0 ? '+' : ''}${kuota.penyesuaian})`}{' '}
                            · terpakai {kuota.terpakai} · menunggu{' '}
                            {kuota.menunggu}
                        </p>
                    </>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        {kuota.alasan ?? 'Belum berhak.'}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
