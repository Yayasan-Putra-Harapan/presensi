import { Head } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import PilihBanyak from '@/Components/pilih-banyak';
import { Badge } from '@/Components/ui/badge';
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
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal, hariIni } from '@/lib/format';
import type { HariLiburItem, Opsi } from '@/types';

type Props = { libur: HariLiburItem[]; opsiUnit: Opsi[]; bolehUbah: boolean };

function DialogLibur({
    libur,
    opsiUnit,
    onClose,
}: {
    libur?: HariLiburItem;
    opsiUnit: Opsi[];
    onClose: () => void;
}) {
    const form = useForm({
        mulai: libur?.mulai ?? hariIni(),
        selesai: libur?.selesai ?? hariIni(),
        keterangan: libur?.keterangan ?? '',
        unit_ids: libur?.unit_ids ?? [],
    });

    return (
        <DialogContent className="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {libur ? 'Ubah hari libur' : 'Tambah hari libur'}
                </DialogTitle>
                <DialogDescription>
                    Pada rentang ini pegawai unit terpilih tidak wajib presensi.
                    Status lampau ikut berubah (dihitung ulang).
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        libur
                            ? endpoint.hariLibur.update(libur.id)
                            : endpoint.hariLibur.store(),
                        { onSuccess: onClose },
                    );
                }}
            >
                <FormField
                    label="Mulai"
                    htmlFor="mulai"
                    error={form.errors.mulai}
                >
                    <Input
                        id="mulai"
                        type="date"
                        value={form.data.mulai}
                        onChange={(e) => {
                            form.setData('mulai', e.target.value);
                            if (form.data.selesai < e.target.value)
                                form.setData('selesai', e.target.value);
                        }}
                        required
                    />
                </FormField>
                <FormField
                    label="Selesai"
                    htmlFor="selesai"
                    error={form.errors.selesai}
                >
                    <Input
                        id="selesai"
                        type="date"
                        value={form.data.selesai}
                        min={form.data.mulai}
                        onChange={(e) =>
                            form.setData('selesai', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Keterangan"
                    htmlFor="keterangan"
                    error={form.errors.keterangan}
                    className="sm:col-span-2"
                >
                    <Input
                        id="keterangan"
                        value={form.data.keterangan}
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                        placeholder="mis. Ujian akhir semester SD"
                        required
                    />
                </FormField>
                <FormField
                    label="Unit"
                    error={form.errors.unit_ids}
                    className="sm:col-span-2"
                    hint="Tidak memilih unit = libur semua unit."
                >
                    <PilihBanyak
                        label="Unit"
                        opsi={opsiUnit}
                        value={form.data.unit_ids}
                        onChange={(v) => form.setData('unit_ids', v)}
                    />
                </FormField>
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

export default function HalamanHariLibur({
    libur,
    opsiUnit,
    bolehUbah,
}: Props) {
    const [dialog, setDialog] = useState<{ libur?: HariLiburItem } | null>(
        null,
    );

    return (
        <div className="flex flex-col gap-6">
            <Head title="Hari Libur" />
            <PageHeader
                title="Hari Libur"
                description="Libur semua unit (mis. hari besar) atau libur satu unit (mis. ujian SD, SMP tetap masuk)."
                actions={
                    bolehUbah && (
                        <Button onClick={() => setDialog({})}>
                            <Plus /> Tambah
                        </Button>
                    )
                }
            />
            {libur.length === 0 ? (
                <Kosong>Belum ada hari libur.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Keterangan</TableHead>
                                <TableHead>Unit</TableHead>
                                {bolehUbah && (
                                    <TableHead className="text-right">
                                        Aksi
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {libur.map((l) => (
                                <TableRow
                                    key={l.id}
                                    className={l.lewat ? 'opacity-60' : ''}
                                >
                                    <TableCell className="whitespace-nowrap">
                                        {l.mulai === l.selesai
                                            ? formatTanggal(l.mulai)
                                            : `${formatTanggal(l.mulai)} – ${formatTanggal(l.selesai)}`}
                                    </TableCell>
                                    <TableCell>{l.keterangan}</TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                l.unit_ids.length === 0
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {l.unit_label}
                                        </Badge>
                                    </TableCell>
                                    {bolehUbah && (
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setDialog({ libur: l })
                                                    }
                                                >
                                                    <Pencil /> Ubah
                                                </Button>
                                                <KonfirmasiAksi
                                                    aksi={endpoint.hariLibur.destroy(
                                                        l.id,
                                                    )}
                                                    judul={`Hapus ${l.keterangan}?`}
                                                    label="Hapus"
                                                    berbahaya
                                                    deskripsi="Jam kerja pada tanggal itu kembali wajib."
                                                />
                                            </div>
                                        </TableCell>
                                    )}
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
                    <DialogLibur
                        libur={dialog.libur}
                        opsiUnit={opsiUnit}
                        onClose={() => setDialog(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
