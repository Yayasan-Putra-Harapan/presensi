import StatusBadge from '@/Components/status-badge';
import type { Kehadiran } from '@/types';

/** Warna status kehadiran. */
export const NADA_KEHADIRAN = {
    tepat_waktu: 'sukses',
    hadir: 'sukses',
    terlambat: 'peringatan',
    dinas_luar: 'info',
    izin: 'info',
    sakit: 'info',
    cuti: 'info',
    alpa: 'bahaya',
    belum: 'netral',
} as const satisfies Record<Kehadiran, string>;

export default function BadgeKehadiran({
    status,
    label,
    className,
}: {
    status: Kehadiran;
    label: string;
    className?: string;
}) {
    return (
        <StatusBadge
            status={status}
            label={label}
            nada={NADA_KEHADIRAN[status]}
            className={className}
        />
    );
}
