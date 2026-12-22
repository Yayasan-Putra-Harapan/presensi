import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import StatusBadge from '@/Components/status-badge';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { endpoint } from '@/lib/endpoint';
import { formatWaktu } from '@/lib/format';
import { rute } from '@/lib/rute';
import type { KotakPersetujuan, Pemohon, TingkatPenyetuju } from '@/types';

const TINGKAT: Record<TingkatPenyetuju, string> = {
    ditunjuk: 'Penyetuju unit',
    kepala_sekolah: 'Kepala sekolah (penyetuju bawaan)',
    cadangan: 'Cadangan (SDM/pimpinan)',
    pengelola: 'Admin/SDM',
};

function KepalaPemohon({
    p,
    tingkat,
}: {
    p: Pemohon;
    tingkat: TingkatPenyetuju;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="font-medium">{p.name}</span>
            {p.unit && <Badge variant="secondary">{p.unit}</Badge>}
            <span className="text-xs text-muted-foreground">
                sebagai {TINGKAT[tingkat]}
            </span>
        </div>
    );
}

function Aksi({
    setujui,
    tolak,
    bukti,
}: {
    setujui: ReturnType<typeof endpoint.izin.proses>;
    tolak: ReturnType<typeof endpoint.izin.proses>;
    bukti?: string | null;
}): ReactNode {
    return (
        <CardFooter className="flex flex-wrap justify-end gap-2">
            {bukti && (
                <Button variant="ghost" size="sm" asChild>
                    <a href={bukti} target="_blank" rel="noreferrer">
                        <FileText /> Bukti
                    </a>
                </Button>
            )}
            <KonfirmasiAksi
                aksi={tolak}
                judul="Tolak pengajuan?"
                label="Tolak"
                berbahaya
                catatan
                catatanWajib
                deskripsi="Tulis alasan penolakan supaya pegawai tahu."
            />
            <KonfirmasiAksi
                aksi={setujui}
                judul="Setujui pengajuan?"
                labelKonfirmasi="Setujui"
                catatan
                trigger={<Button size="sm">Setujui</Button>}
            />
        </CardFooter>
    );
}

export default function HalamanPersetujuan({
    kotak,
}: {
    kotak: KotakPersetujuan;
}) {
    return (
        <div className="flex flex-col gap-6">
            <Head title="Persetujuan" />
            <PageHeader
                title="Persetujuan"
                description="Izin, sakit, cuti, dinas luar, dan pengajuan koreksi yang menunggu Anda. Siapa pun yang berhak memproses lebih dulu akan tercatat sebagai pemroses."
            />

            <Tabs defaultValue="izin">
                <TabsList>
                    <TabsTrigger value="izin">
                        Izin & cuti ({kotak.izin.length})
                    </TabsTrigger>
                    <TabsTrigger value="koreksi">
                        Koreksi ({kotak.koreksi.length})
                    </TabsTrigger>
                    <TabsTrigger value="riwayat">Sudah diproses</TabsTrigger>
                </TabsList>

                <TabsContent value="izin" className="mt-4">
                    {kotak.izin.length === 0 ? (
                        <Kosong>Tidak ada izin atau cuti yang menunggu.</Kosong>
                    ) : (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {kotak.izin.map((i) => (
                                <Card key={i.id}>
                                    <CardHeader>
                                        <KepalaPemohon
                                            p={i.pemohon}
                                            tingkat={i.tingkat}
                                        />
                                        <CardTitle className="text-base">
                                            {i.jenis_cuti ?? i.jenis_label} ·{' '}
                                            {i.rentang}
                                        </CardTitle>
                                        <CardDescription>
                                            {i.jumlah_hari !== null &&
                                                `${i.jumlah_hari} hari · `}
                                            diajukan{' '}
                                            {formatWaktu(i.diajukan_at)}
                                            {i.massal &&
                                                ` · dinas massal oleh ${i.dibuat_oleh}`}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-2 text-sm">
                                        <p>{i.alasan}</p>
                                        {i.kuota && (
                                            <p className="rounded-md bg-muted px-3 py-2 text-xs tabular-nums">
                                                {i.kuota.nama}{' '}
                                                {i.kuota.periode_label}: jatah{' '}
                                                {i.kuota.jatah} · terpakai{' '}
                                                {i.kuota.terpakai} · menunggu{' '}
                                                {i.kuota.menunggu} · sisa{' '}
                                                {i.kuota.sisa}
                                            </p>
                                        )}
                                    </CardContent>
                                    <Aksi
                                        setujui={endpoint.izin.proses(
                                            i.id,
                                            'setujui',
                                        )}
                                        tolak={endpoint.izin.proses(
                                            i.id,
                                            'tolak',
                                        )}
                                        bukti={
                                            i.ada_bukti
                                                ? rute.buktiIzin(i.id)
                                                : null
                                        }
                                    />
                                </Card>
                            ))}
                        </div>
                    )}
                </TabsContent>

                <TabsContent value="koreksi" className="mt-4">
                    {kotak.koreksi.length === 0 ? (
                        <Kosong>
                            Tidak ada pengajuan koreksi yang menunggu.
                        </Kosong>
                    ) : (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {kotak.koreksi.map((p) => (
                                <Card key={p.id}>
                                    <CardHeader>
                                        <KepalaPemohon
                                            p={p.pemohon}
                                            tingkat={p.tingkat}
                                        />
                                        <CardTitle className="text-base">
                                            {p.sesi} · {p.tanggal_label}
                                        </CardTitle>
                                        <CardDescription>
                                            {p.jam_klaim
                                                ? `Jam menurut pegawai ${p.jam_klaim.replace(':', '.')} · `
                                                : ''}
                                            diajukan{' '}
                                            {formatWaktu(p.diajukan_at)}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="text-sm">
                                        {p.alasan}
                                    </CardContent>
                                    <Aksi
                                        setujui={endpoint.koreksi.proses(
                                            p.id,
                                            'setujui',
                                        )}
                                        tolak={endpoint.koreksi.proses(
                                            p.id,
                                            'tolak',
                                        )}
                                        bukti={
                                            p.ada_bukti
                                                ? rute.buktiKoreksi(p.id)
                                                : null
                                        }
                                    />
                                </Card>
                            ))}
                        </div>
                    )}
                </TabsContent>

                <TabsContent value="riwayat" className="mt-4">
                    {kotak.riwayat.length === 0 ? (
                        <Kosong>Belum ada yang diproses.</Kosong>
                    ) : (
                        <ul className="divide-y rounded-xl border bg-card">
                            {kotak.riwayat.map((r) => (
                                <li
                                    key={`${r.tipe}-${r.id}`}
                                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
                                >
                                    <div>
                                        <span className="font-medium">
                                            {r.pemohon.name}
                                        </span>{' '}
                                        ·{' '}
                                        {r.tipe === 'izin'
                                            ? `${r.jenis_cuti ?? r.jenis_label} ${r.rentang}`
                                            : `Koreksi ${r.sesi} ${r.tanggal_label}`}
                                        {r.catatan_proses && (
                                            <div className="text-xs text-muted-foreground">
                                                Catatan: {r.catatan_proses}
                                            </div>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <StatusBadge
                                            status={r.status}
                                            label={r.status_label}
                                        />
                                        {r.diproses_oleh} ·{' '}
                                        {formatWaktu(r.diproses_at)}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </TabsContent>
            </Tabs>
        </div>
    );
}
