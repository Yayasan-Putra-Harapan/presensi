import { Head, router } from '@inertiajs/react';
import { Download, History, Plus } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import Kosong from '@/Components/kosong';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Spinner } from '@/Components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatWaktu } from '@/lib/format';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { DataKuotaCuti, Penyesuaian } from '@/types';

type Props = {
    kuota: DataKuotaCuti;
    penyesuaian?: Penyesuaian[];
    bolehUbah: boolean;
};
type Baris = DataKuotaCuti['baris'][number];

function DialogPenyesuaian({
    baris,
    kuota,
    onClose,
}: {
    baris: Baris;
    kuota: DataKuotaCuti;
    onClose: () => void;
}) {
    const form = useForm({
        user_id: baris.user.id,
        jenis_cuti_id: String(kuota.jenis[0]?.id ?? ''),
        periode: String(kuota.periode),
        jumlah: '',
        alasan: '',
    });

    return (
        <DialogContent className="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Penyesuaian kuota {baris.user.name}</DialogTitle>
                <DialogDescription>
                    Mis. sisa tahun lalu dibawa (+), pro-rata pegawai baru, atau
                    pemotongan cuti bersama (−). Tercatat dan terlihat oleh
                    pegawai.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.kuotaCuti.penyesuaian(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Jenis cuti" error={form.errors.jenis_cuti_id}>
                    <Pilihan
                        value={form.data.jenis_cuti_id}
                        onChange={(v) => form.setData('jenis_cuti_id', v)}
                        opsi={kuota.jenis.map((j) => ({
                            value: String(j.id),
                            label: j.nama,
                        }))}
                    />
                </FormField>
                <div className="grid grid-cols-2 gap-4">
                    <FormField label="Periode" error={form.errors.periode}>
                        <Pilihan
                            value={form.data.periode}
                            onChange={(v) => form.setData('periode', v)}
                            opsi={kuota.opsi_periode}
                        />
                    </FormField>
                    <FormField
                        label="Jumlah hari (+/−)"
                        htmlFor="jumlah"
                        error={form.errors.jumlah}
                    >
                        <Input
                            id="jumlah"
                            type="number"
                            value={form.data.jumlah}
                            onChange={(e) =>
                                form.setData('jumlah', e.target.value)
                            }
                            placeholder="mis. 2 atau -1"
                            required
                        />
                    </FormField>
                </div>
                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={form.errors.alasan}
                >
                    <Input
                        id="alasan"
                        value={form.data.alasan}
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        required
                    />
                </FormField>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />} Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

function DialogRiwayat({
    baris,
    penyesuaian,
    onClose,
}: {
    baris: Baris;
    penyesuaian?: Penyesuaian[];
    onClose: () => void;
}) {
    return (
        <DialogContent className="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Riwayat penyesuaian {baris.user.name}</DialogTitle>
            </DialogHeader>
            {penyesuaian === undefined ? (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Memuat…
                </p>
            ) : penyesuaian.length === 0 ? (
                <Kosong>Belum ada penyesuaian.</Kosong>
            ) : (
                <ul className="divide-y text-sm">
                    {penyesuaian.map((p) => (
                        <li key={p.id} className="py-2">
                            <span className="font-medium tabular-nums">
                                {p.jumlah > 0 ? '+' : ''}
                                {p.jumlah} hari
                            </span>{' '}
                            {p.jenis} {p.periode_label} · {p.alasan}
                            <div className="text-xs text-muted-foreground">
                                {p.oleh ?? '-'} · {formatWaktu(p.waktu)}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <DialogFooter>
                <Button variant="outline" onClick={onClose}>
                    Tutup
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}

export default function HalamanKuotaCuti({
    kuota,
    penyesuaian,
    bolehUbah,
}: Props) {
    const { filter, terapkan } = useFilter({ periode: '', unit: '', q: '' });
    const [sesuaikan, setSesuaikan] = useState<Baris | null>(null);
    const [riwayat, setRiwayat] = useState<Baris | null>(null);

    const bukaRiwayat = (b: Baris) => {
        setRiwayat(b);
        router.reload({ only: ['penyesuaian'], data: { pegawai: b.user.id } });
    };
    const ekspor = new URLSearchParams({
        periode: String(kuota.periode),
        ...(kuota.unit_id ? { unit: String(kuota.unit_id) } : {}),
    }).toString();

    return (
        <div className="flex flex-col gap-6">
            <Head title="Kuota Cuti" />
            <PageHeader
                title={`Kuota cuti periode ${kuota.periode_label}`}
                description="Sisa = jatah (bila berhak) + penyesuaian − terpakai (disetujui) − menunggu. Aturan jenis cuti diatur di Pengaturan → Jenis Cuti."
                actions={
                    <>
                        <Pilihan
                            className="w-32"
                            value={filter.periode || String(kuota.periode)}
                            onChange={(v) => terapkan({ periode: v })}
                            opsi={kuota.opsi_periode}
                        />
                        {kuota.opsi_unit.length > 1 && (
                            <Pilihan
                                className="w-36"
                                value={filter.unit}
                                onChange={(v) => terapkan({ unit: v })}
                                opsi={kuota.opsi_unit}
                                kosongLabel="Semua unit"
                            />
                        )}
                        <KotakCari
                            nilai={filter.q}
                            onCari={(q) => terapkan({ q })}
                            placeholder="Cari pegawai…"
                        />
                        <Button variant="outline" asChild>
                            <a href={`${rute.eksporKuotaCuti}?${ekspor}`}>
                                <Download /> CSV
                            </a>
                        </Button>
                    </>
                }
            />

            {kuota.jenis.length === 0 ? (
                <Kosong>Belum ada jenis cuti berkuota per periode.</Kosong>
            ) : kuota.baris.length === 0 ? (
                <Kosong>Tidak ada pegawai.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Pegawai</TableHead>
                                <TableHead>Unit</TableHead>
                                {kuota.jenis.map((j) => (
                                    <TableHead
                                        key={j.id}
                                        className="text-right"
                                    >
                                        {j.nama}
                                        <div className="text-[10px] font-normal">
                                            jatah · pakai · tunggu · sisa
                                        </div>
                                    </TableHead>
                                ))}
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {kuota.baris.map((b) => (
                                <TableRow key={b.user.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {b.user.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {b.user.nomor_induk ?? '-'} ·{' '}
                                            {b.user.status_kepegawaian ?? '-'}
                                        </div>
                                    </TableCell>
                                    <TableCell>{b.unit}</TableCell>
                                    {kuota.jenis.map((j) => {
                                        const k = b.kuota[String(j.id)];
                                        return (
                                            <TableCell
                                                key={j.id}
                                                className="text-right tabular-nums"
                                            >
                                                {!k ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        tidak berlaku
                                                    </span>
                                                ) : !k.berhak &&
                                                  k.penyesuaian === 0 ? (
                                                    <span
                                                        className="text-xs text-muted-foreground"
                                                        title={k.alasan ?? ''}
                                                    >
                                                        belum berhak
                                                    </span>
                                                ) : (
                                                    <span>
                                                        {k.jatah} · {k.terpakai}{' '}
                                                        · {k.menunggu} ·{' '}
                                                        <span
                                                            className={cn(
                                                                'font-semibold',
                                                                k.sisa <= 0 &&
                                                                    'text-red-600 dark:text-red-400',
                                                            )}
                                                        >
                                                            {k.sisa}
                                                        </span>
                                                    </span>
                                                )}
                                            </TableCell>
                                        );
                                    })}
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => bukaRiwayat(b)}
                                            >
                                                <History /> Riwayat
                                            </Button>
                                            {bolehUbah && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setSesuaikan(b)
                                                    }
                                                >
                                                    <Plus /> Sesuaikan
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            <Dialog
                open={sesuaikan !== null}
                onOpenChange={(o) => !o && setSesuaikan(null)}
            >
                {sesuaikan && (
                    <DialogPenyesuaian
                        baris={sesuaikan}
                        kuota={kuota}
                        onClose={() => setSesuaikan(null)}
                    />
                )}
            </Dialog>
            <Dialog
                open={riwayat !== null}
                onOpenChange={(o) => !o && setRiwayat(null)}
            >
                {riwayat && (
                    <DialogRiwayat
                        baris={riwayat}
                        penyesuaian={penyesuaian}
                        onClose={() => setRiwayat(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
