import { Head, router } from '@inertiajs/react';
import { History, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import PaginationBar from '@/Components/pagination-bar';
import PanelSinkronisasi from '@/Components/panel-sinkronisasi';
import PasswordInput from '@/Components/password-input';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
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
import { useFilter } from '@/hooks/use-filter';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal } from '@/lib/format';
import type {
    InfoSinkronisasi,
    Opsi,
    Paginated,
    Pengguna,
    RiwayatUnit,
} from '@/types';

type Props = {
    pengguna: Paginated<Pengguna>;
    opsiUnit: Opsi[];
    sinkronisasi: InfoSinkronisasi;
    riwayatUnit?: RiwayatUnit[];
    bolehUbah: boolean;
};

function DialogHak({ u, onClose }: { u: Pengguna; onClose: () => void }) {
    const form = useForm({
        role: u.role === 'sdm' ? 'sdm' : '',
        wajib_presensi: u.wajib_presensi,
    });

    return (
        <DialogContent className="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Hak akses {u.name}</DialogTitle>
                <DialogDescription>
                    Identitas, unit, dan peran Master Data tidak bisa diubah di
                    sini. Pengaturan ini tidak tertimpa sinkronisasi.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.pengguna.update(u.id), {
                        onSuccess: onClose,
                    });
                }}
            >
                <label
                    htmlFor="hak-sdm"
                    className="flex items-start gap-3 text-sm"
                >
                    <Switch
                        id="hak-sdm"
                        checked={form.data.role === 'sdm'}
                        onCheckedChange={(v) =>
                            form.setData('role', v ? 'sdm' : '')
                        }
                    />
                    <span>
                        <span className="font-medium">Hak SDM</span>
                        <br />
                        <span className="text-xs text-muted-foreground">
                            Melihat & memproses semua unit, mengatur jam kerja,
                            libur, penyetuju, dan kuota cuti.
                        </span>
                    </span>
                </label>
                <label
                    htmlFor="wajib-presensi"
                    className="flex items-start gap-3 text-sm"
                >
                    <Switch
                        id="wajib-presensi"
                        checked={form.data.wajib_presensi}
                        onCheckedChange={(v) =>
                            form.setData('wajib_presensi', v)
                        }
                    />
                    <span>
                        <span className="font-medium">Wajib presensi</span>
                        <br />
                        <span className="text-xs text-muted-foreground">
                            Matikan untuk pegawai yang dibebaskan (mis. ketua
                            yayasan). Tidak tampil di Pantau & Rekap.
                        </span>
                    </span>
                </label>
                {(form.errors.role || form.errors.wajib_presensi) && (
                    <p className="text-sm text-destructive">
                        {form.errors.role ?? form.errors.wajib_presensi}
                    </p>
                )}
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

function DialogLokal({ u, onClose }: { u?: Pengguna; onClose: () => void }) {
    const form = useForm({
        name: u?.name ?? '',
        email: u?.email ?? '',
        password: '',
        is_active: u?.is_active ?? true,
    });

    return (
        <DialogContent className="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {u ? `Ubah ${u.name}` : 'Tambah admin lokal'}
                </DialogTitle>
                <DialogDescription>
                    Akun lokal hanya untuk admin IT yayasan (tidak presensi).
                    Pegawai login dengan akun Master Data.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        u
                            ? endpoint.pengguna.update(u.id)
                            : endpoint.pengguna.store(),
                        { onSuccess: onClose },
                    );
                }}
            >
                <FormField label="Nama" htmlFor="name" error={form.errors.name}>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Email"
                    htmlFor="email"
                    error={form.errors.email}
                >
                    <Input
                        id="email"
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label={u ? 'Kata sandi baru (opsional)' : 'Kata sandi'}
                    htmlFor="password"
                    error={form.errors.password}
                >
                    <PasswordInput
                        id="password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        required={!u}
                        autoComplete="new-password"
                    />
                </FormField>
                <label className="flex items-center gap-2 text-sm">
                    <Switch
                        checked={form.data.is_active}
                        onCheckedChange={(v) => form.setData('is_active', v)}
                    />{' '}
                    Aktif
                </label>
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

function BarisRiwayat({
    u,
    r,
    bolehUbah,
}: {
    u: Pengguna;
    r: RiwayatUnit;
    bolehUbah: boolean;
}) {
    const [ubah, setUbah] = useState(false);
    const form = useForm({
        mulai: r.mulai,
        selesai: r.selesai ?? '',
        keterangan: r.keterangan ?? '',
    });

    if (!ubah) {
        return (
            <TableRow>
                <TableCell>
                    <Badge variant="secondary">{r.unit}</Badge>{' '}
                    <span className="text-xs text-muted-foreground">
                        {r.kategori_label}
                    </span>
                </TableCell>
                <TableCell className="whitespace-nowrap">
                    {formatTanggal(r.mulai)} –{' '}
                    {r.selesai ? formatTanggal(r.selesai) : 'sekarang'}
                </TableCell>
                <TableCell className="text-xs text-muted-foreground">
                    {r.sumber_label}
                    {r.keterangan && ` · ${r.keterangan}`}
                </TableCell>
                <TableCell className="text-right">
                    {bolehUbah && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setUbah(true)}
                        >
                            <Pencil /> Ubah tanggal
                        </Button>
                    )}
                </TableCell>
            </TableRow>
        );
    }

    return (
        <TableRow>
            <TableCell colSpan={4}>
                <form
                    className="grid gap-2 sm:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.submit(endpoint.pengguna.riwayatUnit(u.id, r.id), {
                            onSuccess: () => {
                                setUbah(false);
                                router.reload({
                                    only: ['riwayatUnit'],
                                    data: { riwayat: u.id },
                                });
                            },
                        });
                    }}
                >
                    <FormField
                        label={`${r.unit} mulai`}
                        error={form.errors.mulai}
                    >
                        <Input
                            type="date"
                            value={form.data.mulai}
                            onChange={(e) =>
                                form.setData('mulai', e.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="Selesai (kosong = masih berlaku)"
                        error={form.errors.selesai}
                    >
                        <Input
                            type="date"
                            value={form.data.selesai}
                            onChange={(e) =>
                                form.setData('selesai', e.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="Keterangan"
                        error={form.errors.keterangan}
                    >
                        <Input
                            value={form.data.keterangan}
                            onChange={(e) =>
                                form.setData('keterangan', e.target.value)
                            }
                            placeholder="mis. SK mutasi no. …"
                        />
                    </FormField>
                    <div className="flex items-end gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing}
                        >
                            Simpan
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => setUbah(false)}
                        >
                            Batal
                        </Button>
                    </div>
                </form>
            </TableCell>
        </TableRow>
    );
}

function DialogRiwayatUnit({
    u,
    riwayat,
    bolehUbah,
    onClose,
}: {
    u: Pengguna;
    riwayat?: RiwayatUnit[];
    bolehUbah: boolean;
    onClose: () => void;
}) {
    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Riwayat unit {u.name}</DialogTitle>
                <DialogDescription>
                    Dibuka/ditutup otomatis oleh sinkronisasi (mutasi,
                    nonaktif). Betulkan tanggal bila tanggal mutasi/keluar
                    sebenarnya berbeda; rekap mengikuti tanggal ini.
                </DialogDescription>
            </DialogHeader>
            {riwayat === undefined ? (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Memuat…
                </p>
            ) : riwayat.length === 0 ? (
                <Kosong>Belum ada riwayat unit.</Kosong>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Unit</TableHead>
                            <TableHead>Rentang</TableHead>
                            <TableHead>Sumber</TableHead>
                            <TableHead />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {riwayat.map((r) => (
                            <BarisRiwayat
                                key={r.id}
                                u={u}
                                r={r}
                                bolehUbah={bolehUbah}
                            />
                        ))}
                    </TableBody>
                </Table>
            )}
            <DialogFooter>
                <Button variant="outline" onClick={onClose}>
                    Tutup
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}

export default function HalamanPengguna({
    pengguna,
    opsiUnit,
    sinkronisasi,
    riwayatUnit,
    bolehUbah,
}: Props) {
    const { filter, terapkan, keHalaman } = useFilter({
        q: '',
        unit: '',
        role: '',
        status: '',
        sumber: '',
        wajib: '',
    });
    const [hak, setHak] = useState<Pengguna | null>(null);
    const [lokal, setLokal] = useState<{ u?: Pengguna } | null>(null);
    const [riwayat, setRiwayat] = useState<Pengguna | null>(null);

    const bukaRiwayat = (u: Pengguna) => {
        setRiwayat(u);
        router.reload({ only: ['riwayatUnit'], data: { riwayat: u.id } });
    };

    return (
        <div className="flex flex-col gap-6">
            <Head title="Pengguna" />
            <PageHeader
                title="Pengguna"
                description="Pegawai disalin dari Master Data (nama, unit, peran, status). Di sini hanya hak SDM, wajib presensi, dan tanggal riwayat unit yang diatur."
                actions={
                    bolehUbah && (
                        <Button variant="outline" onClick={() => setLokal({})}>
                            <Plus /> Admin lokal
                        </Button>
                    )
                }
            />

            {bolehUbah && <PanelSinkronisasi info={sinkronisasi} />}

            <div className="flex flex-wrap gap-2">
                <KotakCari
                    nilai={filter.q}
                    onCari={(q) => terapkan({ q })}
                    placeholder="Cari nama / NIP…"
                />
                <Pilihan
                    className="w-32"
                    value={filter.unit}
                    onChange={(v) => terapkan({ unit: v })}
                    opsi={opsiUnit}
                    kosongLabel="Semua unit"
                />
                <Pilihan
                    className="w-36"
                    value={filter.role}
                    onChange={(v) => terapkan({ role: v })}
                    kosongLabel="Semua hak"
                    opsi={[
                        { value: 'pegawai', label: 'Pegawai' },
                        { value: 'sdm', label: 'SDM' },
                        { value: 'admin', label: 'Admin' },
                    ]}
                />
                <Pilihan
                    className="w-32"
                    value={filter.status}
                    onChange={(v) => terapkan({ status: v })}
                    kosongLabel="Semua status"
                    opsi={[
                        { value: 'aktif', label: 'Aktif' },
                        { value: 'nonaktif', label: 'Nonaktif' },
                    ]}
                />
                <Pilihan
                    className="w-40"
                    value={filter.wajib}
                    onChange={(v) => terapkan({ wajib: v })}
                    kosongLabel="Wajib presensi: semua"
                    opsi={[
                        { value: 'ya', label: 'Wajib presensi' },
                        { value: 'tidak', label: 'Dibebaskan' },
                    ]}
                />
            </div>

            {pengguna.data.length === 0 ? (
                <Kosong>Tidak ada pengguna.</Kosong>
            ) : (
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nama</TableHead>
                                <TableHead>Unit</TableHead>
                                <TableHead>Peran Master Data</TableHead>
                                <TableHead>Hak di aplikasi</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pengguna.data.map((u) => (
                                <TableRow key={u.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {u.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {u.sumber === 'lokal'
                                                ? u.email
                                                : `${u.nomor_induk ?? '-'} · ${u.status_kepegawaian ?? '-'} · masuk ${formatTanggal(u.tanggal_masuk)}`}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {u.unit ? (
                                            <Badge variant="secondary">
                                                {u.unit.kode}
                                            </Badge>
                                        ) : (
                                            '-'
                                        )}
                                        {u.kategori_label && (
                                            <div className="text-xs text-muted-foreground">
                                                {u.kategori_label}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-xs">
                                        {u.sumber === 'lokal'
                                            ? 'Akun lokal'
                                            : u.peran_master_label.join(', ')}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {u.role_label && (
                                                <Badge>{u.role_label}</Badge>
                                            )}
                                            {u.kepala_unit && (
                                                <Badge variant="secondary">
                                                    Kepala unit
                                                </Badge>
                                            )}
                                            {u.pimpinan && (
                                                <Badge variant="secondary">
                                                    Pimpinan
                                                </Badge>
                                            )}
                                            {u.sumber === 'master' &&
                                                !u.wajib_presensi && (
                                                    <Badge variant="outline">
                                                        Tidak wajib presensi
                                                    </Badge>
                                                )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            status={
                                                u.is_active
                                                    ? 'aktif'
                                                    : (u.status_master ??
                                                      'nonaktif')
                                            }
                                            label={
                                                u.is_active
                                                    ? 'Aktif'
                                                    : (u.status_master_label ??
                                                      'Nonaktif')
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            {u.sumber === 'master' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        bukaRiwayat(u)
                                                    }
                                                >
                                                    <History /> Riwayat unit
                                                </Button>
                                            )}
                                            {bolehUbah &&
                                                (u.sumber === 'master' ? (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            setHak(u)
                                                        }
                                                    >
                                                        <Pencil /> Hak
                                                    </Button>
                                                ) : (
                                                    <>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setLokal({ u })
                                                            }
                                                        >
                                                            <Pencil /> Ubah
                                                        </Button>
                                                        <KonfirmasiAksi
                                                            aksi={endpoint.pengguna.destroy(
                                                                u.id,
                                                            )}
                                                            judul={`Hapus ${u.name}?`}
                                                            label="Hapus"
                                                            berbahaya
                                                        />
                                                    </>
                                                ))}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
            <PaginationBar meta={pengguna.meta} onHalaman={keHalaman} />

            <Dialog
                open={hak !== null}
                onOpenChange={(o) => !o && setHak(null)}
            >
                {hak && <DialogHak u={hak} onClose={() => setHak(null)} />}
            </Dialog>
            <Dialog
                open={lokal !== null}
                onOpenChange={(o) => !o && setLokal(null)}
            >
                {lokal && (
                    <DialogLokal u={lokal.u} onClose={() => setLokal(null)} />
                )}
            </Dialog>
            <Dialog
                open={riwayat !== null}
                onOpenChange={(o) => !o && setRiwayat(null)}
            >
                {riwayat && (
                    <DialogRiwayatUnit
                        u={riwayat}
                        riwayat={riwayatUnit}
                        bolehUbah={bolehUbah}
                        onClose={() => setRiwayat(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
