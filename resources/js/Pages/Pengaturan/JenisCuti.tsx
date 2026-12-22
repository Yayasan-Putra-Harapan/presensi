import { Head } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import PilihBanyak from '@/Components/pilih-banyak';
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
import { Switch } from '@/Components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { Textarea } from '@/Components/ui/textarea';
import { useReferensi } from '@/hooks/use-auth';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import type { JenisCutiItem } from '@/types';

type Props = {
    jenis: JenisCutiItem[];
    awalPeriode: string;
    bolehUbah: boolean;
};

const STATUS = [
    { value: 'tetap', label: 'Tetap' },
    { value: 'kontrak', label: 'Kontrak' },
    { value: 'honorer', label: 'Honorer' },
];

function DialogJenis({
    jenis,
    onClose,
}: {
    jenis?: JenisCutiItem;
    onClose: () => void;
}) {
    const referensi = useReferensi();
    const form = useForm({
        kode: jenis?.kode ?? '',
        nama: jenis?.nama ?? '',
        jatah:
            jenis?.jatah !== null && jenis?.jatah !== undefined
                ? String(jenis.jatah)
                : '',
        jatah_per: jenis?.jatah_per ?? 'periode',
        satuan: jenis?.satuan ?? 'hari_kerja',
        masa_kerja_min_bulan: String(jenis?.masa_kerja_min_bulan ?? 0),
        status_kepegawaian: jenis?.status_kepegawaian ?? [],
        wajib_bukti: jenis?.wajib_bukti ?? false,
        is_active: jenis?.is_active ?? true,
        urutan: String(jenis?.urutan ?? 0),
        keterangan: jenis?.keterangan ?? '',
    });
    const { data, setData } = form;

    return (
        <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {jenis ? `Ubah ${jenis.nama}` : 'Tambah jenis cuti'}
                </DialogTitle>
                <DialogDescription>
                    Sisa kuota langsung dihitung dengan aturan baru.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        jenis
                            ? endpoint.jenisCuti.update(jenis.id)
                            : endpoint.jenisCuti.store(),
                        { onSuccess: onClose },
                    );
                }}
            >
                <FormField
                    label="Kode"
                    htmlFor="kode"
                    error={form.errors.kode}
                    hint="Huruf kecil, mis. tahunan. Dipakai ekspor."
                >
                    <Input
                        id="kode"
                        value={data.kode}
                        onChange={(e) => setData('kode', e.target.value)}
                        required
                    />
                </FormField>
                <FormField label="Nama" htmlFor="nama" error={form.errors.nama}>
                    <Input
                        id="nama"
                        value={data.nama}
                        onChange={(e) => setData('nama', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Jatah (hari)"
                    htmlFor="jatah"
                    error={form.errors.jatah}
                    hint="Kosong = tanpa batas"
                >
                    <Input
                        id="jatah"
                        type="number"
                        min={1}
                        value={data.jatah}
                        onChange={(e) => setData('jatah', e.target.value)}
                    />
                </FormField>
                <FormField label="Jatah per" error={form.errors.jatah_per}>
                    <Pilihan
                        value={data.jatah_per}
                        onChange={(v) =>
                            setData('jatah_per', v as 'periode' | 'pengajuan')
                        }
                        opsi={referensi?.jatahCutiPer ?? []}
                    />
                </FormField>
                <FormField label="Dihitung dalam" error={form.errors.satuan}>
                    <Pilihan
                        value={data.satuan}
                        onChange={(v) =>
                            setData(
                                'satuan',
                                v as 'hari_kerja' | 'hari_kalender',
                            )
                        }
                        opsi={referensi?.satuanCuti ?? []}
                    />
                </FormField>
                <FormField
                    label="Masa kerja minimal (bulan)"
                    htmlFor="masa"
                    error={form.errors.masa_kerja_min_bulan}
                >
                    <Input
                        id="masa"
                        type="number"
                        min={0}
                        value={data.masa_kerja_min_bulan}
                        onChange={(e) =>
                            setData('masa_kerja_min_bulan', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Status kepegawaian yang berhak"
                    error={form.errors.status_kepegawaian}
                    className="sm:col-span-2"
                    hint="Tidak memilih = semua status."
                >
                    <PilihBanyak
                        label="Status kepegawaian"
                        opsi={STATUS}
                        value={data.status_kepegawaian}
                        onChange={(v) => setData('status_kepegawaian', v)}
                    />
                </FormField>
                <FormField
                    label="Keterangan"
                    htmlFor="ket"
                    error={form.errors.keterangan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="ket"
                        rows={2}
                        value={data.keterangan}
                        onChange={(e) => setData('keterangan', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Urutan"
                    htmlFor="urutan"
                    error={form.errors.urutan}
                >
                    <Input
                        id="urutan"
                        type="number"
                        min={0}
                        value={data.urutan}
                        onChange={(e) => setData('urutan', e.target.value)}
                    />
                </FormField>
                <div className="grid content-end gap-2">
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={data.wajib_bukti}
                            onCheckedChange={(v) => setData('wajib_bukti', v)}
                        />{' '}
                        Wajib bukti
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={data.is_active}
                            onCheckedChange={(v) => setData('is_active', v)}
                        />{' '}
                        Aktif
                    </label>
                </div>
                <DialogFooter className="sm:col-span-2">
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

export default function HalamanJenisCuti({
    jenis,
    awalPeriode,
    bolehUbah,
}: Props) {
    const [dialog, setDialog] = useState<{ jenis?: JenisCutiItem } | null>(
        null,
    );

    return (
        <div className="flex flex-col gap-6">
            <Head title="Jenis Cuti" />
            <PageHeader
                title="Jenis Cuti"
                description={`Periode kuota dimulai tanggal ${awalPeriode.split('-').reverse().join('/')} setiap tahun. Angka awal hanya contoh; ikuti peraturan yayasan.`}
                actions={
                    bolehUbah && (
                        <Button onClick={() => setDialog({})}>
                            <Plus /> Tambah
                        </Button>
                    )
                }
            />
            <Alert>
                <AlertDescription>
                    Modul sementara: jenis & kuota cuti disimpan di aplikasi ini
                    sampai diputuskan pindah (php artisan cuti:ekspor).
                </AlertDescription>
            </Alert>
            <div className="overflow-x-auto rounded-xl border bg-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Jenis</TableHead>
                            <TableHead>Jatah</TableHead>
                            <TableHead>Syarat</TableHead>
                            <TableHead>Bukti</TableHead>
                            <TableHead>Status</TableHead>
                            {bolehUbah && (
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {jenis.map((j) => (
                            <TableRow key={j.id}>
                                <TableCell>
                                    <div className="font-medium">{j.nama}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {j.kode}
                                        {j.keterangan && ` · ${j.keterangan}`}
                                    </div>
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {j.jatah === null
                                        ? 'Tanpa batas'
                                        : `${j.jatah} ${j.satuan_label.toLowerCase()} ${j.jatah_per === 'periode' ? 'per periode' : 'per pengajuan'}`}
                                </TableCell>
                                <TableCell className="text-xs">
                                    {j.masa_kerja_min_bulan > 0 && (
                                        <div>
                                            Masa kerja ≥{' '}
                                            {j.masa_kerja_min_bulan} bulan
                                        </div>
                                    )}
                                    <div>
                                        {j.status_kepegawaian.length > 0
                                            ? `Status: ${j.status_kepegawaian.join(', ')}`
                                            : 'Semua status'}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    {j.wajib_bukti ? 'Wajib' : '-'}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        status={
                                            j.is_active ? 'aktif' : 'nonaktif'
                                        }
                                        label={
                                            j.is_active ? 'Aktif' : 'Nonaktif'
                                        }
                                    />
                                </TableCell>
                                {bolehUbah && (
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setDialog({ jenis: j })
                                                }
                                            >
                                                <Pencil /> Ubah
                                            </Button>
                                            <KonfirmasiAksi
                                                aksi={endpoint.jenisCuti.destroy(
                                                    j.id,
                                                )}
                                                judul={`Hapus ${j.nama}?`}
                                                label="Hapus"
                                                berbahaya
                                                deskripsi="Jenis yang sudah dipakai tidak bisa dihapus; nonaktifkan saja."
                                            />
                                        </div>
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <Dialog
                open={dialog !== null}
                onOpenChange={(o) => !o && setDialog(null)}
            >
                {dialog && (
                    <DialogJenis
                        jenis={dialog.jenis}
                        onClose={() => setDialog(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
