import { Head } from '@inertiajs/react';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import PaginationBar from '@/Components/pagination-bar';
import StatusBadge from '@/Components/status-badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { formatWaktu } from '@/lib/format';
import type { MetaHalaman, RiwayatDeteksi } from '@/types';

type Props = { riwayat: { data: RiwayatDeteksi[]; meta: MetaHalaman } };

/** Deteksi → Riwayat: log batch mingguan (skenario D01), termasuk yang gagal karena ml-service mati. */
export default function HalamanRiwayatDeteksi({ riwayat }: Props) {
    const { keHalaman } = useFilter({});

    return (
        <div className="flex flex-col gap-6">
            <Head title="Riwayat Deteksi" />
            <PageHeader
                title="Riwayat deteksi"
                description="Setiap batch dicatat per jenis. Batch yang gagal (mis. layanan ML mati) tidak memengaruhi presensi dan bisa diulang dari halaman Anomali GPS atau `php artisan presensi:deteksi-mingguan --minggu=…`."
            />

            {riwayat.data.length === 0 ? (
                <Kosong>Belum pernah ada deteksi.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Mulai</TableHead>
                                <TableHead>Minggu</TableHead>
                                <TableHead>Jenis</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Presensi
                                </TableHead>
                                <TableHead className="text-right">
                                    Dinilai
                                </TableHead>
                                <TableHead className="text-right">
                                    Anomali
                                </TableHead>
                                <TableHead className="text-right">
                                    Durasi
                                </TableHead>
                                <TableHead>Model · pemicu</TableHead>
                                <TableHead>Pesan</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {riwayat.data.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatWaktu(r.mulai_at)}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {r.minggu_label}
                                    </TableCell>
                                    <TableCell>{r.jenis_label}</TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            status={r.status}
                                            label={r.status_label}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {r.jumlah_presensi}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {r.jumlah_diproses}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {r.jumlah_anomali}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {r.durasi_ms === null
                                            ? '-'
                                            : `${(r.durasi_ms / 1000).toFixed(1).replace('.', ',')} dtk`}
                                    </TableCell>
                                    <TableCell className="text-xs text-muted-foreground">
                                        {r.model_versi ?? '-'} · {r.pemicu}
                                        {r.dipicu_oleh && ` (${r.dipicu_oleh})`}
                                    </TableCell>
                                    <TableCell className="max-w-80 text-xs">
                                        {r.pesan ?? '-'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
            <PaginationBar meta={riwayat.meta} onHalaman={keHalaman} />
        </div>
    );
}
