import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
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
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import type { Opsi, PenyetujuPerUnit } from '@/types';

type Props = {
    unit: PenyetujuPerUnit[];
    opsiPegawai: (Opsi & { unit: string | null; nomor_induk: string | null })[];
    bolehUbah: boolean;
};

function DialogTunjuk({
    u,
    opsi,
    onClose,
}: {
    u: PenyetujuPerUnit;
    opsi: Props['opsiPegawai'];
    onClose: () => void;
}) {
    const form = useForm({ unit_id: u.unit.id, user_id: '', keterangan: '' });

    return (
        <DialogContent className="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Tunjuk penyetuju {u.unit.kode}</DialogTitle>
                <DialogDescription>
                    Pengajuan yang masih menunggu otomatis pindah ke penyetuju
                    ini.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.penyetuju.store(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Pegawai" error={form.errors.user_id}>
                    <CariOpsi
                        value={form.data.user_id}
                        onChange={(v) => form.setData('user_id', v)}
                        opsi={opsi.map((o) => ({
                            value: o.value,
                            label: `${o.label}${o.unit ? ` (${o.unit})` : ''}`,
                        }))}
                        placeholder="Cari pegawai…"
                    />
                </FormField>
                <FormField
                    label="Keterangan (opsional)"
                    htmlFor="ket"
                    error={form.errors.keterangan}
                >
                    <Input
                        id="ket"
                        value={form.data.keterangan}
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                        placeholder="mis. Wakil kepala bidang kepegawaian"
                    />
                </FormField>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={form.processing || !form.data.user_id}
                    >
                        {form.processing && <Spinner />} Tunjuk
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanPenyetuju({
    unit,
    opsiPegawai,
    bolehUbah,
}: Props) {
    const [tunjuk, setTunjuk] = useState<PenyetujuPerUnit | null>(null);

    return (
        <div className="flex flex-col gap-6">
            <Head title="Penyetuju" />
            <PageHeader
                title="Penyetuju per unit"
                description="Penyetuju izin, cuti, dinas luar, dan pengajuan koreksi. Urutan: penyetuju yang ditunjuk → kepala sekolah unit (peran Master Data) → SDM & pimpinan. Admin & SDM selalu bisa memproses; tidak ada yang menyetujui pengajuannya sendiri."
            />
            <Alert>
                <AlertDescription>
                    Modul sementara: penunjukan penyetuju disimpan di aplikasi
                    ini sampai diputuskan pindah ke aplikasi lain (php artisan
                    penyetuju:ekspor).
                </AlertDescription>
            </Alert>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {unit.map((u) => (
                    <Card key={u.unit.id}>
                        <CardHeader className="flex flex-row items-start justify-between gap-2">
                            <div>
                                <CardTitle className="text-base">
                                    {u.unit.kode}
                                </CardTitle>
                                <p className="text-xs text-muted-foreground">
                                    {u.unit.nama}
                                </p>
                            </div>
                            {u.memakai_bawaan && (
                                <Badge variant="secondary">
                                    memakai bawaan
                                </Badge>
                            )}
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {u.penyetuju.length === 0 ? (
                                <p className="text-muted-foreground">
                                    Belum ada penyetuju yang ditunjuk.
                                </p>
                            ) : (
                                <ul className="space-y-2">
                                    {u.penyetuju.map((p) => (
                                        <li
                                            key={p.id}
                                            className="flex items-start justify-between gap-2"
                                        >
                                            <div>
                                                <div
                                                    className={
                                                        p.is_active
                                                            ? 'font-medium'
                                                            : 'font-medium line-through'
                                                    }
                                                >
                                                    {p.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {p.keterangan ??
                                                        p.nomor_induk ??
                                                        ''}
                                                    {!p.is_active &&
                                                        ' · nonaktif di Master Data'}
                                                </div>
                                            </div>
                                            {bolehUbah && (
                                                <KonfirmasiAksi
                                                    aksi={endpoint.penyetuju.destroy(
                                                        p.id,
                                                    )}
                                                    judul={`Cabut ${p.name}?`}
                                                    label="Cabut"
                                                    berbahaya
                                                    deskripsi="Pengajuan yang menunggu pindah ke penyetuju berikutnya."
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <p className="text-xs text-muted-foreground">
                                Kepala sekolah:{' '}
                                {u.kepala_sekolah.length > 0
                                    ? u.kepala_sekolah
                                          .map((k) => k.name)
                                          .join(', ')
                                    : 'tidak ada (cadangan: SDM & pimpinan)'}
                            </p>
                            {bolehUbah && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setTunjuk(u)}
                                >
                                    <Plus /> Tunjuk penyetuju
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>
            <Dialog
                open={tunjuk !== null}
                onOpenChange={(o) => !o && setTunjuk(null)}
            >
                {tunjuk && (
                    <DialogTunjuk
                        u={tunjuk}
                        opsi={opsiPegawai}
                        onClose={() => setTunjuk(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
