import { router } from '@inertiajs/react';
import { DatabaseZap, History, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Spinner } from '@/Components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { endpoint } from '@/lib/endpoint';
import { formatWaktu } from '@/lib/format';
import type { InfoSinkronisasi, RiwayatSinkronisasi } from '@/types';

function konflikDari(r: RiwayatSinkronisasi | null): string[] {
    return r?.ringkasan
        ? Object.values(r.ringkasan).flatMap((b) => b.konflik)
        : [];
}

/**
 * Status & tombol sinkronisasi tabel cermin Master Data (unit, gedung, pegawai).
 * Hanya untuk admin; dipasang di halaman Pengguna.
 */
export default function PanelSinkronisasi({
    info,
}: {
    info: InfoSinkronisasi;
}) {
    const [proses, setProses] = useState(false);
    const [riwayatBuka, setRiwayatBuka] = useState(false);

    const meta = info.meta;
    const riwayat = info.data;
    const terakhir = riwayat[0] ?? null;
    const konflik = konflikDari(terakhir);

    // Server menjalankan sinkronisasi, lalu kembali ke halaman ini dengan toast hasilnya. Berhasil
    // atau gagal, riwayat ikut diperbarui karena halaman dimuat ulang.
    const jalankan = () => {
        router.visit(endpoint.sinkronisasi.jalankan().url, {
            method: 'post',
            preserveScroll: true,
            onStart: () => setProses(true),
            onFinish: () => setProses(false),
        });
    };

    return (
        <Card className="gap-3 py-4">
            <CardHeader className="px-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <DatabaseZap className="size-4" /> Sinkronisasi
                            Master Data
                        </CardTitle>
                        <CardDescription>
                            Unit, bangunan, guru, dan karyawan disalin dari
                            Master Data yayasan
                            {meta &&
                                (meta.sumber === 'fake'
                                    ? ' (mode development: fixture lokal)'
                                    : ` (${meta.server ?? 'server tidak diatur'})`)}
                            . Identitasnya hanya bisa diubah di Master Data.
                        </CardDescription>
                    </div>
                    <div className="flex shrink-0 gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setRiwayatBuka(true)}
                            disabled={riwayat.length === 0}
                        >
                            <History /> Riwayat
                        </Button>
                        <Button
                            size="sm"
                            onClick={jalankan}
                            disabled={proses || meta.berjalan}
                        >
                            {proses ? <Spinner /> : <RefreshCw />}
                            Sinkronkan sekarang
                        </Button>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-2 px-4 text-sm">
                {meta.berjalan && !proses && (
                    <p className="text-muted-foreground">
                        Sinkronisasi sedang berjalan…
                    </p>
                )}
                {terakhir ? (
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <StatusBadge
                            status={terakhir.status}
                            label={terakhir.status_label}
                        />
                        <span className="text-muted-foreground">
                            {formatWaktu(
                                terakhir.selesai_at ?? terakhir.mulai_at,
                            )}{' '}
                            · {terakhir.pemicu_label}
                        </span>
                        <span>{terakhir.pesan}</span>
                    </div>
                ) : (
                    info.data && (
                        <p className="text-muted-foreground">
                            Belum pernah disinkronkan. Klik “Sinkronkan
                            sekarang” untuk menarik data dari Master Data.
                        </p>
                    )
                )}
                {meta?.bentrok && (
                    <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-destructive">
                        <p className="flex items-center gap-2 font-medium">
                            <TriangleAlert className="size-4 shrink-0" />
                            Sinkronisasi & login pegawai dihentikan
                        </p>
                        <p className="mt-1 text-xs">{meta.bentrok}</p>
                    </div>
                )}
                {meta && meta.sumber === 'http' && !meta.token_terpasang && (
                    <p className="flex items-center gap-2 text-amber-700 dark:text-amber-300">
                        <TriangleAlert className="size-4 shrink-0" />
                        MDM_API_TOKEN belum diisi di backend. Minta token khusus
                        Presensi Pegawai ke admin Master Data.
                    </p>
                )}
                {konflik.length > 0 && (
                    <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        <p className="flex items-center gap-2 font-medium">
                            <TriangleAlert className="size-4 shrink-0" />
                            {konflik.length} catatan perlu diperiksa
                        </p>
                        <ul className="mt-1 list-disc space-y-0.5 pl-6 text-xs">
                            {konflik.slice(0, 5).map((k) => (
                                <li key={k}>{k}</li>
                            ))}
                        </ul>
                        <p className="mt-1 text-xs">
                            Perbaiki datanya di Master Data, lalu sinkronkan
                            lagi.
                        </p>
                    </div>
                )}
                {meta && (
                    <p className="text-xs text-muted-foreground">
                        {meta.jumlah.unit} unit · {meta.jumlah.gedung} gedung (
                        {meta.jumlah.gedung_tanpa_area} tanpa area) ·{' '}
                        {meta.jumlah.pegawai} pegawai aktif ·{' '}
                        {meta.jumlah.akun_lokal} akun lokal · jadwal otomatis{' '}
                        <code>{meta.jadwal}</code>
                    </p>
                )}
            </CardContent>

            <Dialog open={riwayatBuka} onOpenChange={setRiwayatBuka}>
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Riwayat sinkronisasi</DialogTitle>
                        <DialogDescription>
                            20 sinkronisasi terakhir (tombol, terjadwal, atau
                            perintah artisan).
                        </DialogDescription>
                    </DialogHeader>
                    <div className="overflow-hidden rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Pemicu</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Hasil</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {riwayat.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {formatWaktu(r.mulai_at)}
                                            {r.durasi_detik !== null && (
                                                <div className="text-xs text-muted-foreground">
                                                    {r.durasi_detik} detik
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {r.pemicu_label}
                                            {r.dipicu_oleh && (
                                                <div className="text-xs text-muted-foreground">
                                                    {r.dipicu_oleh.name}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={r.status}
                                                label={r.status_label}
                                            />
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-normal">
                                            {r.pesan}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </DialogContent>
            </Dialog>
        </Card>
    );
}
