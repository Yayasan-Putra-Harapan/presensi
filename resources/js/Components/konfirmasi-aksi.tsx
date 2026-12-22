import type { ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/Components/input-error';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Spinner } from '@/Components/ui/spinner';
import { Textarea } from '@/Components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import type { Endpoint } from '@/lib/endpoint';

/**
 * Tombol + dialog konfirmasi untuk aksi yang mengubah data (hapus, setujui, check-in, ...).
 * `catatan`: tampilkan kolom catatan (wajib bila `catatanWajib`), dikirim sebagai field `catatan`.
 */
export default function KonfirmasiAksi({
    aksi,
    judul,
    deskripsi,
    label,
    labelKonfirmasi,
    trigger,
    berbahaya = false,
    catatan = false,
    catatanWajib = false,
    onSelesai,
}: {
    aksi: Endpoint;
    judul: string;
    deskripsi?: ReactNode;
    label?: string;
    labelKonfirmasi?: string;
    trigger?: ReactNode;
    berbahaya?: boolean;
    catatan?: boolean;
    catatanWajib?: boolean;
    onSelesai?: () => void;
}) {
    const [buka, setBuka] = useState(false);
    const form = useForm({ catatan: '' });

    const jalankan = () => {
        form.submit(aksi, {
            onSuccess: () => {
                setBuka(false);
                form.reset();
                onSelesai?.();
            },
        });
    };

    const pesanError = form.errors.catatan ?? form.errors.aksi;

    return (
        <AlertDialog
            open={buka}
            onOpenChange={(o) => {
                setBuka(o);
                if (!o) {
                    form.clearErrors();
                }
            }}
        >
            <AlertDialogTrigger asChild>
                {trigger ?? (
                    <Button
                        size="sm"
                        variant={berbahaya ? 'destructive' : 'outline'}
                    >
                        {label}
                    </Button>
                )}
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{judul}</AlertDialogTitle>
                    {deskripsi && (
                        <AlertDialogDescription>
                            {deskripsi}
                        </AlertDialogDescription>
                    )}
                </AlertDialogHeader>

                {catatan && (
                    <div className="grid gap-2">
                        <Label htmlFor="catatan-aksi">
                            Catatan{catatanWajib ? '' : ' (opsional)'}
                        </Label>
                        <Textarea
                            id="catatan-aksi"
                            value={form.data.catatan}
                            onChange={(e) =>
                                form.setData('catatan', e.target.value)
                            }
                        />
                    </div>
                )}
                <InputError message={pesanError} />

                <AlertDialogFooter>
                    <AlertDialogCancel disabled={form.processing}>
                        Batal
                    </AlertDialogCancel>
                    <Button
                        variant={berbahaya ? 'destructive' : 'default'}
                        disabled={
                            form.processing ||
                            (catatanWajib && form.data.catatan.trim() === '')
                        }
                        onClick={jalankan}
                    >
                        {form.processing && <Spinner />}
                        {labelKonfirmasi ?? label ?? 'Ya, lanjutkan'}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
