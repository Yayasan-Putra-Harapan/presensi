import { cn } from '@/lib/utils';

type Nada = 'netral' | 'info' | 'sukses' | 'peringatan' | 'bahaya';

/** Warna per nilai status/tingkat dari enum backend. Nilai yang tidak dikenal tampil netral. */
const NADA: Record<string, Nada> = {
    // pengajuan izin, cuti, koreksi
    diajukan: 'peringatan',
    disetujui: 'sukses',
    ditolak: 'bahaya',
    dibatalkan: 'netral',
    // keadaan sesi
    dibuka: 'sukses',
    belum_dibuka: 'info',
    ditutup: 'netral',
    // umum
    aktif: 'sukses',
    nonaktif: 'netral',
    // status Master Data & sinkronisasi
    dihapus: 'bahaya',
    sukses: 'sukses',
    gagal: 'bahaya',
    berjalan: 'peringatan',
    // deteksi anomali & tinjauannya
    anomali: 'bahaya',
    normal: 'netral',
    data_kurang: 'info',
    terkonfirmasi: 'bahaya',
    bukan_anomali: 'sukses',
};

const KELAS: Record<Nada, string> = {
    netral: 'border-border bg-muted text-muted-foreground',
    info: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    sukses: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    peringatan:
        'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200',
    bahaya: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
};

export default function StatusBadge({
    status,
    label,
    nada,
    className,
}: {
    status: string;
    label: string;
    nada?: Nada;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit shrink-0 items-center rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                KELAS[nada ?? NADA[status] ?? 'netral'],
                className,
            )}
        >
            {label}
        </span>
    );
}
