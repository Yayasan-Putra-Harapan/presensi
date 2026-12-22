import FormField from '@/Components/form-field';
import Pilihan from '@/Components/pilihan';
import { Button } from '@/Components/ui/button';
import {
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Spinner } from '@/Components/ui/spinner';
import { Textarea } from '@/Components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal } from '@/lib/format';
import type { Opsi } from '@/types';

export type TargetKoreksi = {
    userId: number;
    nama: string;
    sesiId: number;
    sesi: string;
    tanggal: string;
    status: string;
    jam: string | null;
};

/** Koreksi langsung oleh petugas (PLAN 5.7): alasan wajib, nama petugas dicatat. */
export default function DialogKoreksiLangsung({
    target,
    opsiStatus,
    onClose,
}: {
    target: TargetKoreksi;
    opsiStatus: Opsi[];
    onClose: () => void;
}) {
    const awal = opsiStatus.some((o) => o.value === target.status)
        ? target.status
        : 'hadir';
    const form = useForm({
        user_id: target.userId,
        sesi_presensi_id: target.sesiId,
        tanggal: target.tanggal,
        status: awal,
        jam: target.jam ? target.jam.replace('.', ':') : '',
        alasan: '',
    });

    return (
        <DialogContent className="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Koreksi {target.nama}</DialogTitle>
                <DialogDescription>
                    {target.sesi} · {formatTanggal(target.tanggal)}. Koreksi
                    mengalahkan presensi GPS & izin, dan tercatat atas nama
                    Anda.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.koreksi.langsung(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Status" error={form.errors.status}>
                    <Pilihan
                        value={form.data.status}
                        onChange={(v) => form.setData('status', v)}
                        opsi={opsiStatus}
                    />
                </FormField>
                <FormField
                    label="Jam sebenarnya (opsional)"
                    htmlFor="jam"
                    error={form.errors.jam}
                >
                    <Input
                        id="jam"
                        type="time"
                        value={form.data.jam}
                        onChange={(e) => form.setData('jam', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={form.errors.alasan ?? form.errors.tanggal}
                >
                    <Textarea
                        id="alasan"
                        value={form.data.alasan}
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        placeholder="mis. HP mati, hadir sesuai daftar hadir manual"
                        required
                    />
                </FormField>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />} Simpan koreksi
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}
