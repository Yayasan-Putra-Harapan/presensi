import { cn } from '@/lib/utils';
import type { DataRekap, Kehadiran, SelRekap } from '@/types';

const KODE: Record<Kehadiran, string> = {
    tepat_waktu: 'H',
    hadir: 'H',
    terlambat: 'T',
    dinas_luar: 'D',
    izin: 'I',
    sakit: 'S',
    cuti: 'C',
    alpa: 'A',
    belum: '·',
};

const WARNA: Record<Kehadiran, string> = {
    tepat_waktu:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    hadir: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    terlambat:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    dinas_luar: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    izin: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    sakit: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    cuti: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    alpa: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    belum: 'bg-muted text-muted-foreground',
};

function Kotak({ sel, jenis }: { sel: SelRekap | null; jenis: string }) {
    if (!sel) return <span className="block h-4 w-5" />;
    const judul = `${jenis}: ${sel.status.replace('_', ' ')}${sel.jam ? ` ${sel.jam}` : ''}${sel.menit ? ` (+${sel.menit} mnt)` : ''}${sel.berizin ? ' berizin' : ''}${sel.manual ? ' · manual' : ''}${sel.izin ? ` · ${sel.izin}` : ''}${sel.menunggu ? ' · pengajuan menunggu' : ''}`;

    return (
        <span
            title={judul}
            className={cn(
                'relative block h-4 w-5 rounded-sm text-center text-[10px] leading-4 font-semibold',
                WARNA[sel.status],
            )}
        >
            {KODE[sel.status]}
            {sel.manual && (
                <span className="absolute -top-0.5 -right-0.5 size-1.5 rounded-full bg-violet-600" />
            )}
        </span>
    );
}

/** Matriks pegawai × tanggal: kotak atas = datang, bawah = pulang. Arahkan kursor untuk detail. */
export default function MatriksRekap({ rekap }: { rekap: DataRekap }) {
    return (
        <div className="overflow-x-auto rounded-xl border bg-card">
            <table className="text-xs">
                <thead>
                    <tr className="border-b">
                        <th className="sticky left-0 z-10 bg-card px-3 py-2 text-left font-medium">
                            Pegawai
                        </th>
                        {rekap.tanggal.map((t) => (
                            <th
                                key={t.tanggal}
                                title={t.libur ?? undefined}
                                className={cn(
                                    'px-0.5 py-1 text-center font-normal',
                                    (t.akhir_pekan || t.libur) &&
                                        'bg-muted/60 text-muted-foreground',
                                )}
                            >
                                <div className="tabular-nums">{t.tgl}</div>
                                <div className="text-[9px]">{t.hari}</div>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rekap.baris.map((b) => (
                        <tr key={b.user.id} className="border-b last:border-0">
                            <td
                                className="sticky left-0 z-10 max-w-48 truncate bg-card px-3 py-1.5"
                                title={b.user.name}
                            >
                                <div className="truncate font-medium">
                                    {b.user.name}
                                </div>
                                <div className="text-[10px] text-muted-foreground">
                                    {b.unit}
                                </div>
                            </td>
                            {rekap.tanggal.map((t) => {
                                const h = b.harian[t.tanggal];
                                return (
                                    <td
                                        key={t.tanggal}
                                        className={cn(
                                            'px-0.5 py-1',
                                            (t.akhir_pekan || t.libur) &&
                                                'bg-muted/40',
                                        )}
                                    >
                                        <div className="flex flex-col items-center gap-0.5">
                                            <Kotak
                                                sel={h?.datang ?? null}
                                                jenis="Datang"
                                            />
                                            <Kotak
                                                sel={h?.pulang ?? null}
                                                jenis="Pulang"
                                            />
                                        </div>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function LegendaRekap() {
    return (
        <p className="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
            {(
                [
                    'tepat_waktu',
                    'terlambat',
                    'dinas_luar',
                    'izin',
                    'sakit',
                    'cuti',
                    'alpa',
                    'belum',
                ] as Kehadiran[]
            ).map((k) => (
                <span key={k} className="flex items-center gap-1">
                    <span
                        className={cn(
                            'inline-block h-4 w-5 rounded-sm text-center text-[10px] leading-4 font-semibold',
                            WARNA[k],
                        )}
                    >
                        {KODE[k]}
                    </span>
                    {k === 'tepat_waktu' ? 'hadir' : k.replace('_', ' ')}
                </span>
            ))}
            <span className="flex items-center gap-1">
                <span className="size-1.5 rounded-full bg-violet-600" /> koreksi
                manual
            </span>
            <span>· kotak atas = datang, bawah = pulang</span>
        </p>
    );
}
