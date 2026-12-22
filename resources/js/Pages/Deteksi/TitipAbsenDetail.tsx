import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import FormTinjauan from '@/Components/deteksi/form-tinjauan';
import PetaTitik from '@/Components/deteksi/peta-titik';
import PageHeader from '@/Components/page-header';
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
import { formatJam, formatTanggal } from '@/lib/format';
import type { TitikTengah } from '@/lib/peta';
import { rute } from '@/lib/rute';
import type { DetailTitipAbsen, Opsi } from '@/types';

type Props = DetailTitipAbsen & { opsiTinjauan: Opsi[]; peta: TitikTengah };

/** Rincian satu indikasi titip absen: dua titik di peta, rincian kedua presensi, kejadian lain pasangan ini, tinjauan. */
export default function HalamanDetailTitipAbsen({
    indikasi,
    presensi,
    area,
    kejadian_pasangan,
    opsiTinjauan,
    peta,
}: Props) {
    const pihak = [indikasi.a, indikasi.b];

    return (
        <div className="flex flex-col gap-6">
            <Head title="Titip absen" />
            <PageHeader
                title={`${indikasi.a.name} & ${indikasi.b.name}`}
                description={`${formatTanggal(indikasi.tanggal)} · ${indikasi.jarak_meter.toFixed(1).replace('.', ',')} m · selisih ${indikasi.selisih_detik} detik · ${indikasi.frekuensi}× minggu ini`}
                actions={
                    <Button variant="outline" asChild>
                        <Link href={rute.titipAbsen}>
                            <ArrowLeft /> Kembali
                        </Link>
                    </Button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
                <div className="h-96 overflow-hidden rounded-xl border">
                    <PetaTitik
                        area={area}
                        tengah={peta}
                        titik={presensi.map((p, i) => ({
                            id: p.id,
                            lat: p.latitude,
                            lng: p.longitude,
                            seri: i === 0 ? 0 : 1,
                            keterangan: `${pihak[i].name} · ${formatJam(p.waktu)}`,
                        }))}
                    />
                </div>
                <FormTinjauan
                    endpoint={endpoint.deteksi.tinjauTitipAbsen(indikasi.id)}
                    opsi={opsiTinjauan}
                    sekarang={indikasi}
                />
            </div>

            <Card>
                <CardContent className="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Pegawai</TableHead>
                                <TableHead>Waktu</TableHead>
                                <TableHead>Sesi · gedung</TableHead>
                                <TableHead className="text-right">
                                    Latitude, longitude
                                </TableHead>
                                <TableHead className="text-right">
                                    Akurasi
                                </TableHead>
                                <TableHead>Perangkat</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {presensi.map((p, i) => (
                                <TableRow key={p.id}>
                                    <TableCell>
                                        <span
                                            className="mr-2 inline-block size-2.5 rounded-full"
                                            style={{
                                                background:
                                                    i === 0
                                                        ? 'var(--seri-1)'
                                                        : 'var(--seri-2)',
                                            }}
                                        />
                                        <span className="font-medium">
                                            {pihak[i].name}
                                        </span>
                                        <div className="text-xs text-muted-foreground">
                                            {pihak[i].unit ?? '-'} ·{' '}
                                            {pihak[i].kategori ?? '-'}
                                        </div>
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {formatJam(p.waktu)}:
                                        {p.waktu.slice(17, 19)}
                                    </TableCell>
                                    <TableCell>
                                        {p.sesi} · {p.gedung ?? '-'}
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-xs">
                                        {p.latitude.toFixed(7)},{' '}
                                        {p.longitude.toFixed(7)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {p.akurasi === null
                                            ? '-'
                                            : `±${Math.round(p.akurasi)} m`}
                                    </TableCell>
                                    <TableCell
                                        className="max-w-64 truncate text-xs text-muted-foreground"
                                        title={p.user_agent ?? ''}
                                    >
                                        {p.user_agent ?? '-'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            {kejadian_pasangan.length > 1 && (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm">
                            Kejadian lain pasangan ini (8 minggu terakhir)
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead className="text-right">
                                        Jarak
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Selisih
                                    </TableHead>
                                    <TableHead>Tinjauan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {kejadian_pasangan.map((k) => (
                                    <TableRow
                                        key={k.id}
                                        className={
                                            k.ini ? 'bg-muted/60' : undefined
                                        }
                                    >
                                        <TableCell>
                                            <Link
                                                href={rute.detailTitipAbsen(
                                                    k.id,
                                                )}
                                                className="hover:underline"
                                            >
                                                {formatTanggal(k.tanggal)}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {k.jarak_meter
                                                .toFixed(1)
                                                .replace('.', ',')}{' '}
                                            m
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {k.selisih_detik} dtk
                                        </TableCell>
                                        <TableCell>
                                            {k.tinjauan ? (
                                                <StatusBadge
                                                    status={k.tinjauan}
                                                    label={k.tinjauan.replace(
                                                        '_',
                                                        ' ',
                                                    )}
                                                />
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    Belum
                                                </span>
                                            )}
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
