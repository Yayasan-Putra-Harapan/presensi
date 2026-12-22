import { Head } from '@inertiajs/react';
import { CalendarClock, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import PilihBanyak from '@/Components/pilih-banyak';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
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
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { useReferensi } from '@/hooks/use-auth';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal } from '@/lib/format';
import type { JamKerja, Opsi, OpsiGedung } from '@/types';

type Props = {
    sesi: JamKerja[];
    opsiGedung: OpsiGedung[];
    opsiUnit: (Opsi & { nama: string })[];
    bolehUbah: boolean;
};

const jam = (j: string | null) => (j ? j.replace(':', '.') : '');
const PILIHAN_HARI = [
    { label: 'Sen–Jum', hari: ['1', '2', '3', '4', '5'] },
    { label: 'Sen–Sab', hari: ['1', '2', '3', '4', '5', '6'] },
    { label: 'Sabtu', hari: ['6'] },
];

type Mode =
    | { jenis: 'baru' }
    | { jenis: 'ubah'; sesi: JamKerja }
    | { jenis: 'ganti'; sesi: JamKerja };

function DialogJamKerja({
    mode,
    opsiGedung,
    opsiUnit,
    onClose,
}: {
    mode: Mode;
    opsiGedung: OpsiGedung[];
    opsiUnit: Opsi[];
    onClose: () => void;
}) {
    const referensi = useReferensi();
    const s = mode.jenis === 'baru' ? undefined : mode.sesi;
    const dipakai = (s?.presensi_count ?? 0) > 0;
    const form = useForm({
        nama: s?.nama ?? '',
        jenis: s?.jenis ?? 'datang',
        kategori: s?.kategori ?? ['guru', 'karyawan'],
        unit_ids: s?.unit.map((u) => String(u.id)) ?? [],
        hari: s?.hari.map(String) ?? ['1', '2', '3', '4', '5', '6'],
        jam_mulai: s?.jam_mulai ?? '06:15',
        jam_selesai: s?.jam_selesai ?? '07:30',
        batas_tepat_waktu: s?.batas_tepat_waktu ?? '',
        berlaku_mulai: mode.jenis === 'ganti' ? '' : (s?.berlaku_mulai ?? ''),
        berlaku_sampai: mode.jenis === 'ganti' ? '' : (s?.berlaku_sampai ?? ''),
        gedung_ids: s?.gedung.map((g) => String(g.id)) ?? [],
        keterangan: s?.keterangan ?? '',
        is_active: s?.is_active ?? true,
    });
    const { data, setData } = form;
    const galat = (k: string) =>
        form.errors[k] ??
        Object.entries(form.errors).find(([kunci]) =>
            kunci.startsWith(`${k}.`),
        )?.[1];
    const kunciAturan = mode.jenis === 'ubah' && dipakai;
    // Lokasi sah bawaan = gedung unit terpilih yang punya area (bila admin tidak memilih).
    const bawaan = opsiGedung.filter(
        (g) =>
            g.unit_id !== null &&
            data.unit_ids.includes(String(g.unit_id)) &&
            g.bisa_dipakai,
    );

    const target =
        mode.jenis === 'baru'
            ? endpoint.jamKerja.store()
            : mode.jenis === 'ubah'
              ? endpoint.jamKerja.update(mode.sesi.id)
              : endpoint.jamKerja.ganti(mode.sesi.id);

    return (
        <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>
                    {mode.jenis === 'baru'
                        ? 'Tambah jam kerja'
                        : mode.jenis === 'ubah'
                          ? `Ubah ${s?.nama}`
                          : `Ganti jam ${s?.nama} mulai tanggal…`}
                </DialogTitle>
                <DialogDescription>
                    {mode.jenis === 'ganti'
                        ? 'Jam lama berakhir sehari sebelum tanggal mulai, jam baru dibuat. Rekap lama tetap memakai jam lama.'
                        : 'Satu jam kerja = satu jendela presensi datang atau pulang untuk unit & kategori tertentu.'}
                </DialogDescription>
            </DialogHeader>
            {kunciAturan && (
                <Alert>
                    <AlertDescription>
                        Jam kerja ini sudah dipakai {s?.presensi_count}{' '}
                        presensi. Jam, hari, unit, dan kategori tidak bisa
                        diubah; pakai "Ganti mulai tanggal…".
                    </AlertDescription>
                </Alert>
            )}
            <form
                className="grid gap-4 sm:grid-cols-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(target, { onSuccess: onClose });
                }}
            >
                {mode.jenis === 'ganti' && (
                    <FormField
                        label="Berlaku mulai"
                        htmlFor="berlaku_mulai"
                        error={galat('berlaku_mulai')}
                        className="sm:col-span-6"
                    >
                        <Input
                            id="berlaku_mulai"
                            type="date"
                            value={data.berlaku_mulai}
                            onChange={(e) =>
                                setData('berlaku_mulai', e.target.value)
                            }
                            required
                        />
                    </FormField>
                )}
                <FormField
                    label="Nama"
                    htmlFor="nama"
                    error={galat('nama')}
                    className="sm:col-span-3"
                >
                    <Input
                        id="nama"
                        value={data.nama}
                        onChange={(e) => setData('nama', e.target.value)}
                        placeholder="mis. Datang SD"
                        required
                    />
                </FormField>
                <FormField
                    label="Jenis"
                    error={galat('jenis')}
                    className="sm:col-span-3"
                >
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        className="grid grid-cols-2"
                        value={data.jenis}
                        disabled={kunciAturan}
                        onValueChange={(v) =>
                            v && setData('jenis', v as 'datang' | 'pulang')
                        }
                    >
                        <ToggleGroupItem
                            value="datang"
                            className="data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                        >
                            Datang
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="pulang"
                            className="data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                        >
                            Pulang
                        </ToggleGroupItem>
                    </ToggleGroup>
                </FormField>
                <FormField
                    label="Unit"
                    error={galat('unit_ids')}
                    className="sm:col-span-4"
                >
                    <PilihBanyak
                        label="Unit"
                        opsi={opsiUnit.map((u) => ({
                            ...u,
                            nonaktif: kunciAturan,
                        }))}
                        value={data.unit_ids}
                        onChange={(v) => setData('unit_ids', v)}
                    />
                </FormField>
                <FormField
                    label="Kategori"
                    error={galat('kategori')}
                    className="sm:col-span-2"
                >
                    <PilihBanyak
                        label="Kategori"
                        opsi={(referensi?.kategoriPegawai ?? []).map((k) => ({
                            ...k,
                            nonaktif: kunciAturan,
                        }))}
                        value={data.kategori}
                        onChange={(v) => setData('kategori', v)}
                    />
                </FormField>
                <FormField
                    label="Hari"
                    error={galat('hari')}
                    className="sm:col-span-6"
                    hint={
                        <span className="flex flex-wrap gap-2">
                            Pilih cepat:{' '}
                            {PILIHAN_HARI.map((p) => (
                                <button
                                    key={p.label}
                                    type="button"
                                    disabled={kunciAturan}
                                    className="underline-offset-2 hover:underline"
                                    onClick={() => setData('hari', p.hari)}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </span>
                    }
                >
                    <PilihBanyak
                        label="Hari"
                        opsi={(referensi?.hari ?? []).map((h) => ({
                            value: h.value,
                            label: h.singkat,
                            nonaktif: kunciAturan,
                        }))}
                        value={data.hari}
                        onChange={(v) => setData('hari', v.sort())}
                    />
                </FormField>
                <FormField
                    label="Jam buka"
                    htmlFor="jam_mulai"
                    error={galat('jam_mulai')}
                    className="sm:col-span-2"
                >
                    <Input
                        id="jam_mulai"
                        type="time"
                        value={data.jam_mulai}
                        disabled={kunciAturan}
                        onChange={(e) => setData('jam_mulai', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Jam tutup"
                    htmlFor="jam_selesai"
                    error={galat('jam_selesai')}
                    className="sm:col-span-2"
                >
                    <Input
                        id="jam_selesai"
                        type="time"
                        value={data.jam_selesai}
                        disabled={kunciAturan}
                        onChange={(e) => setData('jam_selesai', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Tepat waktu s.d."
                    htmlFor="batas"
                    error={galat('batas_tepat_waktu')}
                    className="sm:col-span-2"
                    hint="Kosong = status hadir (umumnya untuk pulang)"
                >
                    <Input
                        id="batas"
                        type="time"
                        value={data.batas_tepat_waktu}
                        disabled={kunciAturan}
                        onChange={(e) =>
                            setData('batas_tepat_waktu', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Lokasi sah"
                    error={galat('gedung_ids')}
                    className="sm:col-span-6"
                    hint={
                        data.gedung_ids.length === 0
                            ? `Kosong = bawaan: ${bawaan.map((g) => g.label).join(', ') || 'unit belum punya gedung berarea'}`
                            : 'Gedung abu-abu belum punya area di Master Data.'
                    }
                >
                    <PilihBanyak
                        label="Lokasi sah"
                        value={data.gedung_ids}
                        onChange={(v) => setData('gedung_ids', v)}
                        opsi={opsiGedung
                            .filter((g) => g.is_active)
                            .map((g) => ({
                                value: g.value,
                                label: `${g.label}${g.unit ? ` (${g.unit})` : ''}`,
                                nonaktif: !g.bisa_dipakai,
                                keterangan: g.bisa_dipakai
                                    ? undefined
                                    : 'Area belum digambar di Master Data',
                            }))}
                    />
                </FormField>
                {mode.jenis !== 'ganti' && (
                    <>
                        <FormField
                            label="Berlaku mulai (opsional)"
                            htmlFor="b_mulai"
                            error={galat('berlaku_mulai')}
                            className="sm:col-span-3"
                        >
                            <Input
                                id="b_mulai"
                                type="date"
                                value={data.berlaku_mulai}
                                onChange={(e) =>
                                    setData('berlaku_mulai', e.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            label="Berlaku sampai (opsional)"
                            htmlFor="b_sampai"
                            error={galat('berlaku_sampai')}
                            className="sm:col-span-3"
                        >
                            <Input
                                id="b_sampai"
                                type="date"
                                value={data.berlaku_sampai}
                                onChange={(e) =>
                                    setData('berlaku_sampai', e.target.value)
                                }
                            />
                        </FormField>
                    </>
                )}
                <FormField
                    label="Keterangan"
                    htmlFor="ket"
                    error={galat('keterangan')}
                    className="sm:col-span-6"
                >
                    <Textarea
                        id="ket"
                        value={data.keterangan}
                        onChange={(e) => setData('keterangan', e.target.value)}
                        rows={2}
                    />
                </FormField>
                <label className="flex items-center gap-2 text-sm sm:col-span-6">
                    <Switch
                        checked={data.is_active}
                        onCheckedChange={(v) => setData('is_active', v)}
                    />{' '}
                    Aktif
                </label>
                <DialogFooter className="sm:col-span-6">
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

export default function HalamanJamKerja({
    sesi,
    opsiGedung,
    opsiUnit,
    bolehUbah,
}: Props) {
    const [mode, setMode] = useState<Mode | null>(null);

    return (
        <div className="flex flex-col gap-6">
            <Head title="Jam Kerja" />
            <PageHeader
                title="Jam Kerja"
                description="Jendela presensi datang & pulang per unit. Satu pegawai paling banyak punya satu sesi datang dan satu sesi pulang per hari. Untuk mengubah jam tanpa mengubah rekap lama, pakai Ganti mulai tanggal."
                actions={
                    bolehUbah && (
                        <Button onClick={() => setMode({ jenis: 'baru' })}>
                            <Plus /> Tambah
                        </Button>
                    )
                }
            />
            {sesi.length === 0 ? (
                <Kosong>Belum ada jam kerja.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nama</TableHead>
                                <TableHead>Unit · kategori</TableHead>
                                <TableHead>Hari</TableHead>
                                <TableHead>Jendela</TableHead>
                                <TableHead>Lokasi sah</TableHead>
                                <TableHead>Status</TableHead>
                                {bolehUbah && (
                                    <TableHead className="text-right">
                                        Aksi
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sesi.map((s) => (
                                <TableRow
                                    key={s.id}
                                    className={
                                        !s.is_active || s.masa === 'lampau'
                                            ? 'opacity-60'
                                            : ''
                                    }
                                >
                                    <TableCell>
                                        <div className="font-medium">
                                            {s.nama}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {s.jenis_label}
                                            {s.presensi_count
                                                ? ` · ${s.presensi_count} presensi`
                                                : ''}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {s.unit.map((u) => (
                                                <Badge
                                                    key={u.id}
                                                    variant="secondary"
                                                >
                                                    {u.kode}
                                                </Badge>
                                            ))}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {s.kategori_label}
                                        </div>
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {s.hari_label}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap tabular-nums">
                                        {jam(s.jam_mulai)}–{jam(s.jam_selesai)}
                                        {s.batas_tepat_waktu && (
                                            <div className="text-xs text-muted-foreground">
                                                tepat waktu s.d.{' '}
                                                {jam(s.batas_tepat_waktu)}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-xs">
                                        {s.gedung.map((g) => (
                                            <div
                                                key={g.id}
                                                className={
                                                    g.bisa_dipakai
                                                        ? ''
                                                        : 'text-amber-700 dark:text-amber-400'
                                                }
                                            >
                                                {g.nama}
                                                {!g.bisa_dipakai &&
                                                    ' (tanpa area)'}
                                            </div>
                                        ))}
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            status={
                                                s.is_active
                                                    ? 'aktif'
                                                    : 'nonaktif'
                                            }
                                            label={
                                                s.is_active
                                                    ? 'Aktif'
                                                    : 'Nonaktif'
                                            }
                                        />
                                        {(s.berlaku_mulai ||
                                            s.berlaku_sampai) && (
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {s.berlaku_mulai
                                                    ? formatTanggal(
                                                          s.berlaku_mulai,
                                                      )
                                                    : '…'}{' '}
                                                –{' '}
                                                {s.berlaku_sampai
                                                    ? formatTanggal(
                                                          s.berlaku_sampai,
                                                      )
                                                    : '…'}
                                            </div>
                                        )}
                                        {s.hari_ini_label && (
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                Hari ini: {s.hari_ini_label}
                                            </div>
                                        )}
                                    </TableCell>
                                    {bolehUbah && (
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setMode({
                                                            jenis: 'ubah',
                                                            sesi: s,
                                                        })
                                                    }
                                                >
                                                    <Pencil /> Ubah
                                                </Button>
                                                {s.masa !== 'lampau' && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            setMode({
                                                                jenis: 'ganti',
                                                                sesi: s,
                                                            })
                                                        }
                                                    >
                                                        <CalendarClock /> Ganti
                                                    </Button>
                                                )}
                                                {!s.presensi_count && (
                                                    <KonfirmasiAksi
                                                        aksi={endpoint.jamKerja.destroy(
                                                            s.id,
                                                        )}
                                                        judul={`Hapus ${s.nama}?`}
                                                        label="Hapus"
                                                        berbahaya
                                                    />
                                                )}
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
                open={mode !== null}
                onOpenChange={(o) => !o && setMode(null)}
            >
                {mode && (
                    <DialogJamKerja
                        mode={mode}
                        opsiGedung={opsiGedung}
                        opsiUnit={opsiUnit}
                        onClose={() => setMode(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
