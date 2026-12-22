import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import GrafikSebaran from '@/Components/deteksi/grafik-sebaran';
import {
    PilihMinggu,
    StatusDeteksi,
} from '@/Components/deteksi/status-deteksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import { Card, CardContent } from '@/Components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { rute } from '@/lib/rute';
import type { BarisAnomali, DataAnomali, Opsi, StatusMl } from '@/types';

type Props = {
    data: DataAnomali;
    opsiMinggu: Opsi[];
    opsiTinjauan: Opsi[];
    ml?: StatusMl;
};

const angka = (n: number | null, digit = 2) =>
    n === null ? '-' : n.toFixed(digit).replace('.', ',');

/** Variansi derajat² dalam notasi ilmiah singkat, mis. 4,3e-9. */
const ilmiah = (n: number) =>
    n === 0 ? '0' : n.toExponential(1).replace('.', ',');

function Angka({ label, nilai }: { label: string; nilai: number }) {
    return (
        <Card className="gap-1 py-3">
            <CardContent className="px-4">
                <div className="text-xs text-muted-foreground">{label}</div>
                <div className="text-2xl font-semibold">{nilai}</div>
            </CardContent>
        </Card>
    );
}

const SARING: Opsi[] = [
    { value: 'perlu', label: 'Perlu ditinjau' },
    { value: 'anomali', label: 'Anomali' },
    { value: 'normal', label: 'Normal' },
    { value: 'data_kurang', label: 'Data kurang' },
    { value: 'ditinjau', label: 'Sudah ditinjau' },
];

function lolos(b: BarisAnomali, saring: string): boolean {
    switch (saring) {
        case 'perlu':
            return b.perlu_ditinjau && b.tinjauan === null;
        case 'ditinjau':
            return b.tinjauan !== null;
        case '':
            return true;
        default:
            return b.label === saring;
    }
}

/**
 * Deteksi → Anomali GPS: hasil isolation forest per pegawai-minggu (fitur log10 variansi koordinat).
 * Anomali = pola koordinat terlalu seragam (ciri fake GPS); hanya tanda untuk ditinjau.
 */
export default function HalamanAnomali({ data, opsiMinggu, ml }: Props) {
    const { terapkan } = useFilter({ minggu: '' });
    const [saring, setSaring] = useState('');
    const baris = data.baris.filter((b) => lolos(b, saring));
    const dinilai = data.baris.filter((b) => b.label !== 'data_kurang');

    return (
        <div className="flex flex-col gap-6">
            <Head title="Anomali GPS" />
            <PageHeader
                title={`Anomali GPS · ${data.minggu_label}`}
                description="Isolation forest atas variansi koordinat presensi tiap pegawai selama seminggu. Koordinat yang nyaris tidak berubah (variansi ≈ 0, f ≈ −3) adalah ciri fake GPS. Hasil ini hanya tanda untuk ditinjau; kehadiran pegawai tidak berubah."
                actions={
                    <PilihMinggu
                        key={data.minggu}
                        minggu={data.minggu}
                        opsi={opsiMinggu}
                        onGanti={(minggu) => terapkan({ minggu })}
                    />
                }
            />

            <StatusDeteksi status={data.status} ml={ml} />

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <Angka
                    label="Pegawai dinilai"
                    nilai={data.ringkasan.diproses}
                />
                <Angka label="Anomali" nilai={data.ringkasan.anomali} />
                <Angka
                    label="Data kurang (< 3 presensi)"
                    nilai={data.ringkasan.data_kurang}
                />
                <Angka
                    label="Perlu ditinjau"
                    nilai={data.ringkasan.perlu_ditinjau}
                />
                <Angka
                    label="Sudah ditinjau"
                    nilai={data.ringkasan.sudah_ditinjau}
                />
            </div>

            {data.baris.length === 0 ? (
                <Kosong>
                    Belum ada hasil deteksi untuk minggu ini. Pilih minggu lain
                    atau tekan “Jalankan deteksi”.
                </Kosong>
            ) : (
                <>
                    <Card>
                        <CardContent className="flex flex-col gap-2">
                            <div className="text-sm font-medium">
                                Sebaran fitur f_lon × f_lat
                            </div>
                            <p className="text-xs text-muted-foreground">
                                f = log10(10¹⁰ · variansi + ε). GPS asli
                                bergetar beberapa meter sehingga f sekitar 1–2;
                                koordinat palsu yang tetap jatuh di sekitar −3.
                                Ambang skor model {angka(data.ambang, 3)} (
                                {data.model_versi}). Klik titik untuk membuka
                                rinciannya.
                            </p>
                            <GrafikSebaran
                                titik={dinilai.map((b) => ({
                                    id: b.id,
                                    x: b.f_lon,
                                    y: b.f_lat,
                                    seri: b.label === 'anomali' ? 1 : 0,
                                    judul: b.user.name,
                                    rincian: `skor ${angka(b.skor, 3)} · ±${angka(b.simpangan_m, 1)} m · ${b.jumlah_presensi} presensi`,
                                }))}
                                namaSeri={['Normal', 'Anomali']}
                                labelX="f_lon"
                                labelY="f_lat"
                                tautan={rute.detailAnomali}
                            />
                        </CardContent>
                    </Card>

                    <div className="flex items-center gap-2">
                        <Pilihan
                            className="w-44"
                            value={saring}
                            onChange={setSaring}
                            opsi={SARING}
                            kosongLabel="Semua hasil"
                        />
                        <span className="text-xs text-muted-foreground">
                            {baris.length} dari {data.baris.length} pegawai
                        </span>
                    </div>

                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Pegawai</TableHead>
                                    <TableHead className="text-right">
                                        Presensi
                                    </TableHead>
                                    <TableHead className="text-right">
                                        var lat / lon (°²)
                                    </TableHead>
                                    <TableHead className="text-right">
                                        f_lat / f_lon
                                    </TableHead>
                                    <TableHead className="text-right">
                                        ± meter
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Skor
                                    </TableHead>
                                    <TableHead>Hasil</TableHead>
                                    <TableHead>Tinjauan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {baris.map((b) => (
                                    <TableRow key={b.id}>
                                        <TableCell>
                                            <Link
                                                href={rute.detailAnomali(b.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {b.user.name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {b.user.unit ?? '-'} ·{' '}
                                                {b.user.kategori ?? '-'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.jumlah_presensi}
                                        </TableCell>
                                        <TableCell className="text-right text-xs tabular-nums">
                                            {ilmiah(b.var_lat)} /{' '}
                                            {ilmiah(b.var_lon)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(b.f_lat)} / {angka(b.f_lon)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(b.simpangan_m, 1)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(b.skor, 3)}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={b.label}
                                                label={b.label_label}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {b.tinjauan ? (
                                                <StatusBadge
                                                    status={b.tinjauan}
                                                    label={
                                                        b.tinjauan_label ?? ''
                                                    }
                                                />
                                            ) : b.perlu_ditinjau ? (
                                                <span className="text-xs text-amber-700 dark:text-amber-400">
                                                    Perlu ditinjau
                                                    {b.label === 'normal' &&
                                                        ' (sampel acak)'}
                                                </span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    -
                                                </span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </>
            )}
        </div>
    );
}
