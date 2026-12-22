import { Head } from '@inertiajs/react';
import { ExternalLink, MapPinOff } from 'lucide-react';
import { useState } from 'react';
import PageHeader from '@/Components/page-header';
import PetaPresensi from '@/Components/presensi/peta-presensi';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { formatWaktu } from '@/lib/format';
import type { TitikTengah } from '@/lib/peta';
import { cn } from '@/lib/utils';
import type { Gedung } from '@/types';

type Props = { gedung: Gedung[]; peta: TitikTengah; mdmUrl: string };

/** Master → Gedung: cermin bangunan Master Data, baca-saja. Area diubah di Master Data (Bangunan → Area). */
export default function HalamanGedung({ gedung, peta, mdmUrl }: Props) {
    const berarea = gedung.filter((g) => g.punya_area && g.is_active);
    const tanpaArea = gedung.filter((g) => !g.punya_area && g.is_active);
    const [pilih, setPilih] = useState<number | null>(null);
    const tampil =
        pilih === null ? berarea : berarea.filter((g) => g.id === pilih);

    return (
        <div className="flex flex-col gap-6">
            <Head title="Gedung" />
            <PageHeader
                title="Gedung"
                description="Dari Master Data (baca-saja). Gedung yang punya area bisa dipakai sebagai lokasi sah di Jam Kerja. Area diubah di Master Data lalu ikut setelah sinkronisasi."
                actions={
                    <Button variant="outline" asChild>
                        <a
                            href={`${mdmUrl}/bangunan`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink /> Buka Master Data
                        </a>
                    </Button>
                }
            />

            {tanpaArea.length > 0 && (
                <Alert>
                    <MapPinOff />
                    <AlertDescription>
                        {tanpaArea.length} gedung belum punya area:{' '}
                        {tanpaArea.map((g) => g.nama).join(', ')}. Pegawai tidak
                        bisa presensi di gedung itu sampai areanya digambar di
                        Master Data.
                    </AlertDescription>
                </Alert>
            )}

            <div className="h-80 overflow-hidden rounded-xl border">
                <PetaPresensi
                    area={tampil.map((g) => ({
                        id: g.id,
                        nama: g.nama,
                        poligon: g.poligon,
                    }))}
                    lokasi={null}
                    tengah={peta}
                />
            </div>

            <div className="overflow-x-auto rounded-xl border bg-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Gedung</TableHead>
                            <TableHead>Unit</TableHead>
                            <TableHead>Area</TableHead>
                            <TableHead>Dipakai</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {gedung.map((g) => (
                            <TableRow
                                key={g.id}
                                className={cn(
                                    pilih === g.id && 'bg-muted/60',
                                    !g.is_active && 'opacity-60',
                                )}
                            >
                                <TableCell>
                                    <div className="font-medium">{g.nama}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {g.kode} · sinkron{' '}
                                        {formatWaktu(g.synced_at)}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    {g.unit ? (
                                        <Badge variant="secondary">
                                            {g.unit.kode}
                                        </Badge>
                                    ) : (
                                        '-'
                                    )}
                                </TableCell>
                                <TableCell>
                                    {g.punya_area ? (
                                        <span className="text-sm">
                                            {g.jumlah_titik} titik
                                        </span>
                                    ) : (
                                        <span className="text-sm text-amber-700 dark:text-amber-400">
                                            Belum ada area
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {g.sesi_count
                                        ? `${g.sesi_count} jam kerja`
                                        : '-'}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        status={
                                            g.is_active ? 'aktif' : 'nonaktif'
                                        }
                                        label={
                                            g.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif di Master Data'
                                        }
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <div className="flex justify-end gap-1">
                                        {g.punya_area && g.is_active && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setPilih(
                                                        pilih === g.id
                                                            ? null
                                                            : g.id,
                                                    )
                                                }
                                            >
                                                {pilih === g.id
                                                    ? 'Semua'
                                                    : 'Lihat di peta'}
                                            </Button>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={g.master_area_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink /> Ubah area
                                            </a>
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
