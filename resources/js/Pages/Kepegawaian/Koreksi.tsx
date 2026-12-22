import { Head, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import InputBukti from '@/Components/input-bukti';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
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
import { Textarea } from '@/Components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal } from '@/lib/format';
import { rute } from '@/lib/rute';
import type { PengajuanKoreksi } from '@/types';

type Props = {
    pengajuan: PengajuanKoreksi[];
    batas: string;
    batasHari: number;
};

function DialogKoreksi({
    sesi,
    tanggal,
    onClose,
}: {
    sesi: string;
    tanggal: string;
    onClose: () => void;
}) {
    const form = useForm({
        sesi_presensi_id: sesi,
        tanggal,
        jam_klaim: '',
        alasan: '',
        bukti: null as File | null,
    });

    return (
        <DialogContent className="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    Ajukan koreksi {formatTanggal(tanggal)}
                </DialogTitle>
                <DialogDescription>
                    Untuk lupa presensi atau GPS gagal padahal hadir. Bila
                    disetujui, status menjadi hadir (manual).
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.koreksi.store(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField
                    label="Jam sebenarnya (opsional)"
                    htmlFor="jam_klaim"
                    error={form.errors.jam_klaim}
                >
                    <Input
                        id="jam_klaim"
                        type="time"
                        value={form.data.jam_klaim}
                        onChange={(e) =>
                            form.setData('jam_klaim', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={
                        form.errors.alasan ??
                        form.errors.sesi_presensi_id ??
                        form.errors.tanggal
                    }
                >
                    <Textarea
                        id="alasan"
                        value={form.data.alasan}
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        placeholder="mis. lupa menekan presensi pulang setelah rapat"
                        required
                    />
                </FormField>
                <FormField
                    label="Bukti (opsional)"
                    htmlFor="bukti"
                    error={form.errors.bukti}
                >
                    <InputBukti
                        id="bukti"
                        value={form.data.bukti}
                        onChange={(f) => form.setData('bukti', f)}
                    />
                </FormField>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />} Kirim
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanKoreksi({ pengajuan, batas, batasHari }: Props) {
    const { url } = usePage();
    // Dari tombol "Ajukan koreksi" di riwayat presensi: ?sesi=ID&tanggal=YYYY-MM-DD
    const [dialog, setDialog] = useState<{
        sesi: string;
        tanggal: string;
    } | null>(() => {
        const q = new URLSearchParams(url.split('?')[1] ?? '');
        const sesi = q.get('sesi');
        const tanggal = q.get('tanggal');

        return sesi && tanggal ? { sesi, tanggal } : null;
    });

    return (
        <div className="flex flex-col gap-6">
            <Head title="Koreksi" />
            <PageHeader
                title="Pengajuan Koreksi"
                description={`Lupa presensi atau GPS gagal? Ajukan dari Riwayat di halaman Presensi Saya pada sesi berstatus alpa, paling lambat H+${batasHari} (sejak ${formatTanggal(batas)}).`}
                actions={
                    <Button variant="outline" asChild>
                        <a href={rute.presensi}>Buka riwayat presensi</a>
                    </Button>
                }
            />

            <Alert>
                <AlertDescription>
                    Koreksi tidak menambah catatan GPS. Rekap menandainya
                    sebagai "manual" dan mencatat siapa yang menyetujui.
                </AlertDescription>
            </Alert>

            {pengajuan.length === 0 ? (
                <Kosong>Belum ada pengajuan koreksi.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Sesi</TableHead>
                                <TableHead>Alasan</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pengajuan.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {p.tanggal_label}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {p.sesi}
                                        {p.jam_klaim && (
                                            <div className="text-xs text-muted-foreground">
                                                jam{' '}
                                                {p.jam_klaim.replace(':', '.')}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="max-w-xs text-sm">
                                        <p className="line-clamp-2">
                                            {p.alasan}
                                        </p>
                                        {p.catatan_proses && (
                                            <p className="text-xs text-muted-foreground">
                                                Catatan: {p.catatan_proses}
                                            </p>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            status={p.status}
                                            label={p.status_label}
                                        />
                                        {p.penyetuju &&
                                            p.penyetuju.length > 0 && (
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    Penyetuju:{' '}
                                                    {p.penyetuju.join(', ')}
                                                </div>
                                            )}
                                        {p.diproses_oleh && (
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                oleh {p.diproses_oleh}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            {p.ada_bukti && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <a
                                                        href={rute.buktiKoreksi(
                                                            p.id,
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <FileText /> Bukti
                                                    </a>
                                                </Button>
                                            )}
                                            {p.status === 'diajukan' && (
                                                <KonfirmasiAksi
                                                    aksi={endpoint.koreksi.proses(
                                                        p.id,
                                                        'batalkan',
                                                    )}
                                                    judul="Batalkan pengajuan koreksi?"
                                                    label="Batalkan"
                                                    berbahaya
                                                />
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
                open={dialog !== null}
                onOpenChange={(o) => !o && setDialog(null)}
            >
                {dialog && (
                    <DialogKoreksi
                        sesi={dialog.sesi}
                        tanggal={dialog.tanggal}
                        onClose={() => setDialog(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
