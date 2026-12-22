import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import FormTinjauan from '@/Components/deteksi/form-tinjauan';
import PetaTitik from '@/Components/deteksi/peta-titik';
import PageHeader from '@/Components/page-header';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal, formatJam } from '@/lib/format';
import type { TitikTengah } from '@/lib/peta';
import { rute } from '@/lib/rute';
import type { DetailAnomali, Opsi } from '@/types';

type Props = DetailAnomali & { opsiTinjauan: Opsi[]; peta: TitikTengah };

const angka = (n: number | null, digit = 2) =>
    n === null ? '-' : n.toFixed(digit).replace('.', ',');

function Nilai({
    label,
    nilai,
    catatan,
}: {
    label: string;
    nilai: string;
    catatan?: string;
}) {
    return (
        <div>
            <div className="text-xs text-muted-foreground">{label}</div>
            <div className="text-lg font-semibold tabular-nums">{nilai}</div>
            {catatan && (
                <div className="text-xs text-muted-foreground">{catatan}</div>
            )}
        </div>
    );
}

/** Rincian satu pegawai-minggu: angka fitur, skor vs ambang, peta semua titik, presensi harian, tinjauan. */
export default function HalamanDetailAnomali({
    deteksi,
    presensi,
    area,
    riwayat,
    opsiTinjauan,
    peta,
}: Props) {
    const unik = new Set(presensi.map((p) => `${p.latitude},${p.longitude}`))
        .size;
    const anomali = deteksi.label === 'anomali';

    return (
        <div className="flex flex-col gap-6">
            <Head title={`Anomali · ${deteksi.user.name}`} />
            <PageHeader
                title={`${deteksi.user.name} · ${deteksi.minggu_label}`}
                description={`${deteksi.user.unit ?? '-'} · ${deteksi.user.kategori ?? '-'}${deteksi.user.nomor_induk ? ` · ${deteksi.user.nomor_induk}` : ''} · model ${deteksi.model_versi}`}
                actions={
                    <Button variant="outline" asChild>
                        <Link
                            href={`${rute.anomali}?minggu=${deteksi.minggu_mulai}`}
                        >
                            <ArrowLeft /> Kembali
                        </Link>
                    </Button>
                }
            />

            <Card>
                <CardContent className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    <div>
                        <div className="text-xs text-muted-foreground">
                            Hasil model
                        </div>
                        <StatusBadge
                            status={deteksi.label}
                            label={deteksi.label_label}
                            className="mt-1"
                        />
                    </div>
                    <Nilai
                        label="Skor s(x, n)"
                        nilai={angka(deteksi.skor, 3)}
                        catatan={
                            deteksi.ambang === null
                                ? undefined
                                : `ambang ${angka(deteksi.ambang, 3)} · ${anomali ? 'di atas' : 'di bawah'} ambang`
                        }
                    />
                    <Nilai
                        label="f_lat / f_lon"
                        nilai={`${angka(deteksi.f_lat)} / ${angka(deteksi.f_lon)}`}
                        catatan={`ε = ${deteksi.eps ?? '-'}`}
                    />
                    <Nilai
                        label="Variansi lat / lon (°²)"
                        nilai={`${deteksi.var_lat.toExponential(1)} / ${deteksi.var_lon.toExponential(1)}`}
                    />
                    <Nilai
                        label="Simpangan posisi"
                        nilai={`±${angka(deteksi.simpangan_m, 1)} m`}
                        catatan="GPS asli biasanya ±3–15 m"
                    />
                    <Nilai
                        label="Titik berbeda"
                        nilai={`${unik} dari ${presensi.length}`}
                        catatan={
                            unik === 1 && presensi.length > 1
                                ? 'semua koordinat persis sama'
                                : undefined
                        }
                    />
                </CardContent>
            </Card>

            <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
                <div className="h-96 overflow-hidden rounded-xl border">
                    <PetaTitik
                        area={area}
                        tengah={peta}
                        titik={presensi.map((p) => ({
                            id: p.id,
                            lat: p.latitude,
                            lng: p.longitude,
                            seri: anomali ? 1 : 0,
                            keterangan: `${formatTanggal(p.tanggal)} ${formatJam(p.waktu)} · ${p.sesi}`,
                        }))}
                    />
                </div>
                <FormTinjauan
                    endpoint={endpoint.deteksi.tinjauAnomali(deteksi.id)}
                    opsi={opsiTinjauan}
                    sekarang={deteksi}
                />
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-sm">
                        Presensi minggu ini
                    </CardTitle>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Waktu</TableHead>
                                <TableHead>Sesi</TableHead>
                                <TableHead>Gedung</TableHead>
                                <TableHead className="text-right">
                                    Latitude
                                </TableHead>
                                <TableHead className="text-right">
                                    Longitude
                                </TableHead>
                                <TableHead className="text-right">
                                    Akurasi
                                </TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {presensi.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatTanggal(p.tanggal)}{' '}
                                        {formatJam(p.waktu)}
                                    </TableCell>
                                    <TableCell>{p.sesi}</TableCell>
                                    <TableCell>{p.gedung ?? '-'}</TableCell>
                                    <TableCell className="text-right font-mono text-xs">
                                        {p.latitude.toFixed(7)}
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-xs">
                                        {p.longitude.toFixed(7)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {p.akurasi === null
                                            ? '-'
                                            : `±${Math.round(p.akurasi)} m`}
                                    </TableCell>
                                    <TableCell>
                                        <BadgeKehadiran
                                            status={p.status}
                                            label={p.status_label}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            {riwayat.length > 1 && (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm">
                            Minggu-minggu sebelumnya
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Minggu</TableHead>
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
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {riwayat.map((r) => (
                                    <TableRow
                                        key={r.id}
                                        className={
                                            r.id === deteksi.id
                                                ? 'bg-muted/60'
                                                : undefined
                                        }
                                    >
                                        <TableCell>
                                            <Link
                                                href={rute.detailAnomali(r.id)}
                                                className="hover:underline"
                                            >
                                                {r.minggu_label}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(r.f_lat)} / {angka(r.f_lon)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(r.simpangan_m, 1)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {angka(r.skor, 3)}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={r.label}
                                                label={r.label.replace(
                                                    '_',
                                                    ' ',
                                                )}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
