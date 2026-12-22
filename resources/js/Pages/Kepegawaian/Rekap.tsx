import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import Kosong from '@/Components/kosong';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import MatriksRekap, {
    LegendaRekap,
} from '@/Components/presensi/matriks-rekap';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Input } from '@/Components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { useFilter } from '@/hooks/use-filter';
import { rute } from '@/lib/rute';
import type { DataRekap, RingkasanKehadiran } from '@/types';

type Props = {
    rekap: DataRekap;
    filter: {
        dari: string;
        sampai: string;
        unit: string | null;
        q: string | null;
    };
};

const persen = (p: number | null) =>
    p === null ? '-' : `${String(p).replace('.', ',')}%`;

function BarisRingkasan({ r }: { r: Omit<RingkasanKehadiran, 'jumlah'> }) {
    return (
        <>
            <TableCell className="text-right tabular-nums">
                {r.hari_wajib}
            </TableCell>
            <TableCell className="text-right tabular-nums">{r.hadir}</TableCell>
            <TableCell className="text-right tabular-nums">
                {r.terlambat}
                {r.menit_terlambat > 0 && (
                    <span className="text-muted-foreground">
                        {' '}
                        ({r.menit_terlambat}′)
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {r.dinas_luar}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {r.izin} / {r.sakit} / {r.cuti}
            </TableCell>
            <TableCell className="text-right tabular-nums">{r.alpa}</TableCell>
            <TableCell className="text-right tabular-nums">
                {r.pulang_tidak_tercatat}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {r.koreksi_manual}
            </TableCell>
            <TableCell className="text-right font-medium tabular-nums">
                {persen(r.persen)}
            </TableCell>
        </>
    );
}

export default function HalamanRekap({ rekap, filter: awal }: Props) {
    const { filter, terapkan } = useFilter({
        dari: '',
        sampai: '',
        unit: '',
        q: '',
    });
    const [dari, setDari] = useState(awal.dari);
    const [sampai, setSampai] = useState(awal.sampai);
    const query = (jenis: string) =>
        new URLSearchParams({
            dari: rekap.dari,
            sampai: rekap.sampai,
            jenis,
            ...(rekap.unit_id ? { unit: String(rekap.unit_id) } : {}),
        }).toString();

    return (
        <div className="flex flex-col gap-6">
            <Head title="Rekap" />
            <PageHeader
                title={`Rekap ${rekap.label}`}
                description="Persen hadir = hari hadir (termasuk dinas luar) ÷ (hari wajib − izin − sakit − cuti). Status hari mengikuti sesi datang; sesi pulang dilaporkan sebagai pulang tidak tercatat. Rumus menunggu kesepakatan tertulis."
                actions={
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline">
                                <Download /> Unduh CSV
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                                <a
                                    href={`${rute.eksporRekap}?${query('ringkasan')}`}
                                >
                                    Ringkasan per pegawai
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <a
                                    href={`${rute.eksporRekap}?${query('harian')}`}
                                >
                                    Harian (jam datang & pulang)
                                </a>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                }
            />

            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    terapkan({ dari, sampai });
                }}
            >
                <Input
                    type="date"
                    className="w-40"
                    value={dari}
                    onChange={(e) => setDari(e.target.value)}
                    aria-label="Dari"
                />
                <span className="pb-2 text-sm text-muted-foreground">s.d.</span>
                <Input
                    type="date"
                    className="w-40"
                    value={sampai}
                    onChange={(e) => setSampai(e.target.value)}
                    aria-label="Sampai"
                />
                <Button type="submit" variant="outline">
                    Tampilkan
                </Button>
                {rekap.opsi_unit.length > 1 && (
                    <Pilihan
                        className="w-36"
                        value={filter.unit}
                        onChange={(v) => terapkan({ unit: v })}
                        opsi={rekap.opsi_unit}
                        kosongLabel="Semua unit"
                    />
                )}
                <KotakCari
                    nilai={filter.q}
                    onCari={(q) => terapkan({ q })}
                    placeholder="Cari pegawai…"
                />
            </form>

            {rekap.baris.length === 0 ? (
                <Kosong>
                    Tidak ada pegawai wajib presensi pada rentang & unit ini.
                </Kosong>
            ) : (
                <Tabs defaultValue="ringkasan">
                    <TabsList>
                        <TabsTrigger value="ringkasan">Ringkasan</TabsTrigger>
                        <TabsTrigger value="harian">Matriks harian</TabsTrigger>
                    </TabsList>
                    <TabsContent value="ringkasan" className="mt-4">
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Pegawai</TableHead>
                                        <TableHead>Unit</TableHead>
                                        <TableHead className="text-right">
                                            Wajib
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Hadir
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Terlambat
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Dinas
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Izin/Sakit/Cuti
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Alpa
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Pulang tdk tercatat
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Manual
                                        </TableHead>
                                        <TableHead className="text-right">
                                            %
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rekap.baris.map((b) => (
                                        <TableRow key={b.user.id}>
                                            <TableCell>
                                                <div className="font-medium">
                                                    {b.user.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {b.user.nomor_induk ?? '-'}{' '}
                                                    · {b.user.kategori} ·{' '}
                                                    {b.user
                                                        .status_kepegawaian ??
                                                        '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell>{b.unit}</TableCell>
                                            <BarisRingkasan r={b.ringkasan} />
                                        </TableRow>
                                    ))}
                                    <TableRow className="bg-muted/50 font-medium">
                                        <TableCell colSpan={2}>
                                            Total {rekap.baris.length} pegawai
                                        </TableCell>
                                        <BarisRingkasan r={rekap.total} />
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                    </TabsContent>
                    <TabsContent value="harian" className="mt-4 space-y-3">
                        <LegendaRekap />
                        <MatriksRekap rekap={rekap} />
                    </TabsContent>
                </Tabs>
            )}
        </div>
    );
}
