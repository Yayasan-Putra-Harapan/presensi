import { Head, usePoll } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import DialogKoreksiLangsung from '@/Components/dialog-koreksi-langsung';
import type { TargetKoreksi } from '@/Components/dialog-koreksi-langsung';
import Kosong from '@/Components/kosong';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { formatTanggal } from '@/lib/format';
import type { DataPantau, SelKehadiran } from '@/types';

type Props = { pantau: DataPantau };

function Angka({
    label,
    nilai,
    kelas,
}: {
    label: string;
    nilai: number;
    kelas?: string;
}) {
    return (
        <Card className="gap-1 py-3">
            <CardContent className="px-4">
                <div className="text-xs text-muted-foreground">{label}</div>
                <div
                    className={`text-2xl font-semibold tabular-nums ${kelas ?? ''}`}
                >
                    {nilai}
                </div>
            </CardContent>
        </Card>
    );
}

function Sel({
    sel,
    boleh,
    onKoreksi,
}: {
    sel: SelKehadiran | null;
    boleh: boolean;
    onKoreksi: (sel: SelKehadiran) => void;
}) {
    if (!sel) return <span className="text-xs text-muted-foreground">-</span>;

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <BadgeKehadiran
                status={sel.status}
                label={
                    sel.jam
                        ? `${sel.status_label} ${sel.jam}`
                        : sel.status_label
                }
            />
            {sel.menit_terlambat > 0 && (
                <span className="text-xs text-amber-700 dark:text-amber-400">
                    +{sel.menit_terlambat} mnt{sel.berizin && ' (berizin)'}
                </span>
            )}
            {sel.manual && (
                <span
                    className="text-xs text-muted-foreground"
                    title={`${sel.alasan_koreksi ?? ''} · ${sel.dikoreksi_oleh ?? ''}`}
                >
                    manual
                </span>
            )}
            {sel.izin && sel.sumber === 'izin' && (
                <span className="text-xs text-muted-foreground">
                    {sel.izin}
                </span>
            )}
            {(sel.menunggu_izin || sel.menunggu_koreksi) && (
                <span className="text-xs text-amber-700 dark:text-amber-400">
                    pengajuan menunggu
                </span>
            )}
            {sel.gedung && (
                <span className="text-xs text-muted-foreground">
                    {sel.gedung}
                    {sel.akurasi !== null && ` ±${Math.round(sel.akurasi)} m`}
                </span>
            )}
            {boleh && sel.status !== 'belum' && (
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-6"
                    aria-label="Koreksi"
                    onClick={() => onKoreksi(sel)}
                >
                    <Pencil className="size-3" />
                </Button>
            )}
        </div>
    );
}

export default function HalamanPantau({ pantau }: Props) {
    const { filter, terapkan } = useFilter({ tanggal: '', unit: '', q: '' });
    const [koreksi, setKoreksi] = useState<TargetKoreksi | null>(null);
    const d = pantau.ringkasan.datang;

    // Hari ini: perbarui tiap 30 detik (PLAN 4.5).
    usePoll(30_000, { only: ['pantau'] }, { autoStart: pantau.hari_ini });

    const buka = (b: DataPantau['baris'][number], sel: SelKehadiran) =>
        setKoreksi({
            userId: b.user.id,
            nama: b.user.name,
            sesiId: sel.sesi_id,
            sesi: sel.sesi,
            tanggal: pantau.tanggal,
            status: sel.status,
            jam: sel.jam,
        });

    return (
        <div className="flex flex-col gap-6">
            <Head title="Pantau" />
            <PageHeader
                title={`Pantau ${pantau.hari_ini ? 'hari ini' : ''}`}
                description={`${pantau.tanggal_label}${pantau.hari_ini ? ' · diperbarui otomatis tiap 30 detik' : ''}${pantau.batas_koreksi ? ` · koreksi langsung sejak ${formatTanggal(pantau.batas_koreksi)}` : ''}`}
                actions={
                    <>
                        <Input
                            type="date"
                            className="w-40"
                            value={filter.tanggal || pantau.tanggal}
                            onChange={(e) =>
                                terapkan({ tanggal: e.target.value })
                            }
                        />
                        {pantau.opsi_unit.length > 1 && (
                            <Pilihan
                                className="w-36"
                                value={filter.unit}
                                onChange={(v) => terapkan({ unit: v })}
                                opsi={pantau.opsi_unit}
                                kosongLabel="Semua unit"
                            />
                        )}
                        <KotakCari
                            nilai={filter.q}
                            onCari={(q) => terapkan({ q })}
                            placeholder="Cari pegawai…"
                        />
                    </>
                }
            />

            {pantau.libur.length > 0 && (
                <Alert>
                    <AlertDescription>
                        Libur:{' '}
                        {pantau.libur
                            .map((l) => `${l.keterangan} (${l.unit})`)
                            .join(', ')}
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <Angka label="Wajib datang" nilai={pantau.ringkasan.total} />
                <Angka
                    label="Hadir (termasuk dinas)"
                    nilai={pantau.ringkasan.hadir}
                    kelas="text-emerald-600 dark:text-emerald-400"
                />
                <Angka
                    label="Terlambat"
                    nilai={d.terlambat}
                    kelas="text-amber-600 dark:text-amber-400"
                />
                <Angka
                    label="Izin / sakit / cuti"
                    nilai={d.izin + d.sakit + d.cuti}
                    kelas="text-sky-600 dark:text-sky-400"
                />
                <Angka label="Belum" nilai={d.belum} />
                <Angka
                    label="Alpa"
                    nilai={d.alpa}
                    kelas="text-red-600 dark:text-red-400"
                />
            </div>

            {pantau.baris.length === 0 ? (
                <Kosong>
                    Tidak ada pegawai yang wajib presensi pada tanggal ini.
                </Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Pegawai</TableHead>
                                <TableHead>Unit</TableHead>
                                <TableHead>Datang</TableHead>
                                <TableHead>Pulang</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pantau.baris.map((b) => (
                                <TableRow key={b.user.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {b.user.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {b.user.nomor_induk ?? '-'} ·{' '}
                                            {b.user.kategori}
                                        </div>
                                    </TableCell>
                                    <TableCell>{b.unit}</TableCell>
                                    <TableCell>
                                        <Sel
                                            sel={b.datang}
                                            boleh={b.boleh_koreksi}
                                            onKoreksi={(s) => buka(b, s)}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <Sel
                                            sel={b.pulang}
                                            boleh={b.boleh_koreksi}
                                            onKoreksi={(s) => buka(b, s)}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            <Dialog
                open={koreksi !== null}
                onOpenChange={(o) => !o && setKoreksi(null)}
            >
                {koreksi && (
                    <DialogKoreksiLangsung
                        target={koreksi}
                        opsiStatus={pantau.status_koreksi}
                        onClose={() => setKoreksi(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
