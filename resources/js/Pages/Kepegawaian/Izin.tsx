import { Head, router, usePage } from '@inertiajs/react';
import { FileText, Pencil, Plus, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import FormField from '@/Components/form-field';
import FormIzin from '@/Components/form-izin';
import type { DataIzin } from '@/Components/form-izin';
import InputBukti from '@/Components/input-bukti';
import KartuKuota from '@/Components/kartu-kuota';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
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
import { formatTanggal, hariIni } from '@/lib/format';
import { rute } from '@/lib/rute';
import type {
    Izin,
    JenisCutiPegawai,
    KuotaCuti,
    Opsi,
    Penyesuaian,
} from '@/types';

type Props = {
    pegawai: boolean;
    pengajuan: Izin[];
    jenisCuti: JenisCutiPegawai[];
    kuota: KuotaCuti[];
    penyesuaian: Penyesuaian[];
    batasSusulan: string;
    dinas?: (Opsi & { unit: string | null })[] | null;
    bolehDinas: boolean;
};

function awal(tanggal: string, izin?: Izin): DataIzin {
    return izin
        ? {
              jenis: izin.jenis,
              jenis_cuti_id: izin.jenis_cuti_id
                  ? String(izin.jenis_cuti_id)
                  : '',
              tanggal_mulai: izin.tanggal_mulai,
              tanggal_selesai: izin.tanggal_selesai,
              jam_mulai: izin.jam_mulai ?? '',
              jam_selesai: izin.jam_selesai ?? '',
              alasan: izin.alasan,
              bukti: null,
          }
        : {
              jenis: 'sakit',
              jenis_cuti_id: '',
              tanggal_mulai: tanggal,
              tanggal_selesai: tanggal,
              jam_mulai: '',
              jam_selesai: '',
              alasan: '',
              bukti: null,
          };
}

function DialogIzin({
    izin,
    tanggal,
    jenisCuti,
    onClose,
}: {
    izin?: Izin;
    tanggal: string;
    jenisCuti: JenisCutiPegawai[];
    onClose: () => void;
}) {
    const form = useForm<DataIzin>(awal(tanggal, izin));

    return (
        <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>
                    {izin
                        ? 'Ubah pengajuan'
                        : 'Ajukan izin, sakit, cuti, atau dinas luar'}
                </DialogTitle>
                <DialogDescription>
                    Status kehadiran pada rentang ini berubah otomatis setelah
                    penyetuju unit menyetujui.
                </DialogDescription>
            </DialogHeader>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        izin
                            ? endpoint.izin.update(izin.id)
                            : endpoint.izin.store(),
                        { onSuccess: onClose },
                    );
                }}
                className="grid gap-4"
            >
                <FormIzin
                    data={form.data}
                    setData={form.setData}
                    errors={form.errors}
                    jenisCuti={jenisCuti}
                    sudahAdaBukti={izin?.ada_bukti}
                />
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}{' '}
                        {izin ? 'Simpan' : 'Kirim pengajuan'}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

function DialogDinas({
    opsi,
    onClose,
}: {
    opsi: (Opsi & { unit: string | null })[] | null | undefined;
    onClose: () => void;
}) {
    const tanggal = hariIni();
    const form = useForm({
        user_ids: [] as string[],
        tanggal_mulai: tanggal,
        tanggal_selesai: tanggal,
        jam_mulai: '',
        jam_selesai: '',
        alasan: '',
        bukti: null as File | null,
    });
    const [cari, setCari] = useState('');
    const daftar = useMemo(
        () =>
            (opsi ?? []).filter((o) =>
                `${o.label} ${o.unit ?? ''}`
                    .toLowerCase()
                    .includes(cari.toLowerCase()),
            ),
        [opsi, cari],
    );
    const pilih = (id: string, ya: boolean) =>
        form.setData(
            'user_ids',
            ya
                ? [...form.data.user_ids, id]
                : form.data.user_ids.filter((x) => x !== id),
        );

    return (
        <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Dinas luar massal</DialogTitle>
                <DialogDescription>
                    Satu surat tugas untuk beberapa pegawai. Pegawai lain
                    langsung disetujui; dinas Anda sendiri menunggu penyetuju
                    lain.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.izin.dinas(), { onSuccess: onClose });
                }}
            >
                <FormField
                    label={`Pegawai (${form.data.user_ids.length} dipilih)`}
                    error={form.errors.user_ids}
                    className="sm:col-span-2"
                >
                    <Input
                        placeholder="Cari nama atau unit…"
                        value={cari}
                        onChange={(e) => setCari(e.target.value)}
                    />
                    <div className="max-h-48 overflow-y-auto rounded-md border p-2">
                        {opsi == null ? (
                            <p className="flex items-center gap-2 p-2 text-sm text-muted-foreground">
                                <Spinner /> Memuat pegawai…
                            </p>
                        ) : (
                            daftar.map((o) => (
                                <label
                                    key={o.value}
                                    className="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-muted"
                                >
                                    <Checkbox
                                        checked={form.data.user_ids.includes(
                                            o.value,
                                        )}
                                        onCheckedChange={(v) =>
                                            pilih(o.value, v === true)
                                        }
                                    />
                                    <span className="flex-1">{o.label}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {o.unit}
                                    </span>
                                </label>
                            ))
                        )}
                    </div>
                </FormField>
                <FormField
                    label="Tanggal mulai"
                    htmlFor="d_mulai"
                    error={form.errors.tanggal_mulai}
                >
                    <Input
                        id="d_mulai"
                        type="date"
                        value={form.data.tanggal_mulai}
                        onChange={(e) =>
                            form.setData('tanggal_mulai', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Tanggal selesai"
                    htmlFor="d_selesai"
                    error={form.errors.tanggal_selesai}
                >
                    <Input
                        id="d_selesai"
                        type="date"
                        value={form.data.tanggal_selesai}
                        onChange={(e) =>
                            form.setData('tanggal_selesai', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Jam mulai (opsional)"
                    htmlFor="d_jam_mulai"
                    error={form.errors.jam_mulai}
                >
                    <Input
                        id="d_jam_mulai"
                        type="time"
                        value={form.data.jam_mulai}
                        onChange={(e) =>
                            form.setData('jam_mulai', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Jam selesai (opsional)"
                    htmlFor="d_jam_selesai"
                    error={form.errors.jam_selesai}
                >
                    <Input
                        id="d_jam_selesai"
                        type="time"
                        value={form.data.jam_selesai}
                        onChange={(e) =>
                            form.setData('jam_selesai', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Keperluan (nomor & perihal surat tugas)"
                    htmlFor="d_alasan"
                    error={form.errors.alasan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="d_alasan"
                        value={form.data.alasan}
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Surat tugas (wajib)"
                    htmlFor="d_bukti"
                    error={form.errors.bukti}
                    className="sm:col-span-2"
                >
                    <InputBukti
                        id="d_bukti"
                        value={form.data.bukti}
                        onChange={(f) => form.setData('bukti', f)}
                    />
                </FormField>
                <DialogFooter className="sm:col-span-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={
                            form.processing || form.data.user_ids.length === 0
                        }
                    >
                        {form.processing && <Spinner />} Simpan dinas luar
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanIzin({
    pegawai,
    pengajuan,
    jenisCuti,
    kuota,
    penyesuaian,
    batasSusulan,
    dinas,
    bolehDinas,
}: Props) {
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    // "Tidak bisa hadir?" dari halaman Presensi membuka form langsung (?ajukan=1&tanggal=…).
    const [dialog, setDialog] = useState<{
        izin?: Izin;
        tanggal: string;
    } | null>(() =>
        pegawai && query.get('ajukan') === '1'
            ? { tanggal: query.get('tanggal') ?? hariIni() }
            : null,
    );
    const [dialogDinas, setDialogDinas] = useState(false);

    const bukaDinas = () => {
        setDialogDinas(true);
        if (dinas == null) router.reload({ only: ['dinas'] });
    };

    return (
        <div className="flex flex-col gap-6">
            <Head title="Izin & Cuti" />
            <PageHeader
                title="Izin & Cuti"
                description={`Ajukan sakit, izin (termasuk datang terlambat/pulang cepat), cuti, atau dinas luar. Pengajuan susulan paling lambat sejak ${formatTanggal(batasSusulan)}.`}
                actions={
                    <>
                        {bolehDinas && (
                            <Button variant="outline" onClick={bukaDinas}>
                                <Users /> Dinas luar massal
                            </Button>
                        )}
                        {pegawai && (
                            <Button
                                onClick={() =>
                                    setDialog({ tanggal: hariIni() })
                                }
                            >
                                <Plus /> Ajukan
                            </Button>
                        )}
                    </>
                }
            />

            {pegawai && kuota.length > 0 && (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {kuota.map((k) => (
                        <KartuKuota key={k.jenis_cuti_id} kuota={k} />
                    ))}
                </div>
            )}

            {pegawai ? (
                pengajuan.length === 0 ? (
                    <Kosong>Belum ada pengajuan.</Kosong>
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Jenis</TableHead>
                                    <TableHead>Rentang</TableHead>
                                    <TableHead>Alasan</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Aksi
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pengajuan.map((i) => (
                                    <TableRow key={i.id}>
                                        <TableCell className="whitespace-nowrap">
                                            <div className="font-medium">
                                                {i.jenis_cuti ?? i.jenis_label}
                                            </div>
                                            {i.massal && (
                                                <div className="text-xs text-muted-foreground">
                                                    Dinas massal oleh{' '}
                                                    {i.dibuat_oleh}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {i.rentang}
                                            {i.jumlah_hari !== null && (
                                                <div className="text-xs text-muted-foreground">
                                                    {i.jumlah_hari} hari
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="max-w-xs text-sm">
                                            <p className="line-clamp-2">
                                                {i.alasan}
                                            </p>
                                            {i.catatan_proses && (
                                                <p className="text-xs text-muted-foreground">
                                                    Catatan: {i.catatan_proses}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={i.status}
                                                label={i.status_label}
                                            />
                                            {i.penyetuju &&
                                                i.penyetuju.length > 0 && (
                                                    <div className="mt-1 text-xs text-muted-foreground">
                                                        Penyetuju:{' '}
                                                        {i.penyetuju.join(', ')}
                                                    </div>
                                                )}
                                            {i.diproses_oleh && (
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    oleh {i.diproses_oleh}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                {i.ada_bukti && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <a
                                                            href={rute.buktiIzin(
                                                                i.id,
                                                            )}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        >
                                                            <FileText /> Bukti
                                                        </a>
                                                    </Button>
                                                )}
                                                {i.status === 'diajukan' && (
                                                    <>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDialog({
                                                                    izin: i,
                                                                    tanggal:
                                                                        i.tanggal_mulai,
                                                                })
                                                            }
                                                        >
                                                            <Pencil /> Ubah
                                                        </Button>
                                                        <KonfirmasiAksi
                                                            aksi={endpoint.izin.proses(
                                                                i.id,
                                                                'batalkan',
                                                            )}
                                                            judul="Batalkan pengajuan?"
                                                            label="Batalkan"
                                                            berbahaya
                                                            deskripsi={`${i.jenis_cuti ?? i.jenis_label} ${i.rentang} akan dibatalkan.`}
                                                        />
                                                    </>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )
            ) : (
                <Alert>
                    <AlertDescription>
                        Akun Anda tidak wajib presensi, jadi tidak mengajukan
                        izin. Gunakan tombol dinas luar massal untuk pegawai.
                    </AlertDescription>
                </Alert>
            )}

            {pegawai && penyesuaian.length > 0 && (
                <section className="space-y-2">
                    <h2 className="text-sm font-semibold">
                        Riwayat penyesuaian kuota
                    </h2>
                    <ul className="space-y-1 text-sm">
                        {penyesuaian.map((p) => (
                            <li key={p.id} className="text-muted-foreground">
                                <span className="font-medium text-foreground tabular-nums">
                                    {p.jumlah > 0 ? '+' : ''}
                                    {p.jumlah} hari
                                </span>{' '}
                                {p.jenis} periode {p.periode_label} · {p.alasan}
                                {p.oleh && ` · ${p.oleh}`}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <Dialog
                open={dialog !== null}
                onOpenChange={(o) => !o && setDialog(null)}
            >
                {dialog && (
                    <DialogIzin
                        key={dialog.izin?.id ?? 'baru'}
                        izin={dialog.izin}
                        tanggal={dialog.tanggal}
                        jenisCuti={jenisCuti}
                        onClose={() => setDialog(null)}
                    />
                )}
            </Dialog>
            <Dialog open={dialogDinas} onOpenChange={setDialogDinas}>
                {dialogDinas && (
                    <DialogDinas
                        opsi={dinas}
                        onClose={() => setDialogDinas(false)}
                    />
                )}
            </Dialog>
        </div>
    );
}
