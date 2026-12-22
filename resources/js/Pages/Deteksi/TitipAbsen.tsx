import { Head, Link } from '@inertiajs/react';
import {
    PilihMinggu,
    StatusDeteksi,
} from '@/Components/deteksi/status-deteksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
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
import { formatJam, formatTanggal } from '@/lib/format';
import { rute } from '@/lib/rute';
import type { DataTitipAbsen, Opsi } from '@/types';

type Props = { data: DataTitipAbsen; opsiMinggu: Opsi[] };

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

/**
 * Deteksi → Titip Absen (aturan, bukan ML): dua pegawai berbeda presensi berdekatan dalam jarak dan
 * waktu, pola satu orang memegang dua akun. Pasangan yang berulang dalam seminggu diurutkan di atas.
 */
export default function HalamanTitipAbsen({ data, opsiMinggu }: Props) {
    const { terapkan } = useFilter({ minggu: '' });
    const { jarak_meter, selisih_detik } = data.aturan;

    return (
        <div className="flex flex-col gap-6">
            <Head title="Titip Absen" />
            <PageHeader
                title={`Titip absen · ${data.minggu_label}`}
                description={`Dua presensi pegawai berbeda pada hari yang sama yang berjarak ≤ ${String(jarak_meter).replace('.', ',')} m dan berselisih ≤ ${selisih_detik} detik. Bisa juga kebetulan (berangkat bersama), jadi pasangan yang berulang lebih patut diperiksa.`}
                actions={
                    <PilihMinggu
                        key={data.minggu}
                        minggu={data.minggu}
                        opsi={opsiMinggu}
                        onGanti={(minggu) => terapkan({ minggu })}
                    />
                }
            />

            <StatusDeteksi status={data.status} />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Angka label="Indikasi" nilai={data.ringkasan.indikasi} />
                <Angka
                    label="Pasangan pegawai"
                    nilai={data.ringkasan.pasangan}
                />
                <Angka
                    label="Pasangan berulang"
                    nilai={data.ringkasan.berulang}
                />
                <Angka
                    label="Sudah ditinjau"
                    nilai={data.ringkasan.sudah_ditinjau}
                />
            </div>

            {data.baris.length === 0 ? (
                <Kosong>Tidak ada indikasi titip absen pada minggu ini.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Presensi pertama</TableHead>
                                <TableHead>Presensi kedua</TableHead>
                                <TableHead className="text-right">
                                    Jarak
                                </TableHead>
                                <TableHead className="text-right">
                                    Selisih
                                </TableHead>
                                <TableHead className="text-right">
                                    Kali seminggu
                                </TableHead>
                                <TableHead>Tinjauan</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {data.baris.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="whitespace-nowrap">
                                        <Link
                                            href={rute.detailTitipAbsen(b.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {formatTanggal(b.tanggal)}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {b.gedung ?? '-'}
                                        </div>
                                    </TableCell>
                                    {[b.a, b.b].map((p) => (
                                        <TableCell key={p.id}>
                                            <div className="font-medium">
                                                {p.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {formatJam(p.waktu)} · {p.sesi}{' '}
                                                · {p.unit ?? '-'}
                                            </div>
                                        </TableCell>
                                    ))}
                                    <TableCell className="text-right tabular-nums">
                                        {b.jarak_meter
                                            .toFixed(1)
                                            .replace('.', ',')}{' '}
                                        m
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {b.selisih_detik} dtk
                                    </TableCell>
                                    <TableCell className="text-right font-medium tabular-nums">
                                        {b.frekuensi}×
                                    </TableCell>
                                    <TableCell>
                                        {b.tinjauan ? (
                                            <StatusBadge
                                                status={b.tinjauan}
                                                label={b.tinjauan_label ?? ''}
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
                </div>
            )}
        </div>
    );
}
