import type { FormDataType } from '@inertiajs/core';
import { useForm as useFormInertia } from '@inertiajs/react';
import { toast } from 'sonner';
import type { Endpoint } from '@/lib/endpoint';

type Errors<T> = Partial<Record<keyof T & string, string>> &
    Record<string, string | undefined>;

type OpsiKirim = {
    onSuccess?: () => void;
    /** Pertahankan posisi gulir setelah halaman dimuat ulang (bawaan: ya). */
    preserveScroll?: boolean;
};

/**
 * `useForm` Inertia dengan perilaku aplikasi ini:
 *  - `submit(endpoint.x.y(), {onSuccess})` mengirim ke route web (metode + URL dari Ziggy);
 *  - pesan sukses/gagal dari server tampil sebagai toast lewat flash (lihat app.tsx);
 *  - error validasi per field masuk `errors`; error pada field yang tidak ada di form
 *    (mis. "aksi", "kamar") tetap terlihat sebagai toast;
 *  - aksi yang ditolak server (AksiDitolak → toast galat + redirect back) TIDAK memanggil
 *    `onSuccess`, jadi dialog tetap terbuka dan isian tidak hilang.
 */
export function useForm<T extends FormDataType<T>>(awal: T) {
    const form = useFormInertia<T>(awal);

    const submit = (target: Endpoint, opsi: OpsiKirim = {}) => {
        form.submit(target, {
            preserveScroll: opsi.preserveScroll ?? true,
            onSuccess: (page) => {
                if (page.flash.toast?.jenis === 'error') return;
                opsi.onSuccess?.();
            },
            onError: (errors) => {
                const kunci = Object.keys(errors);
                const luar = kunci.filter((k) => !(k in form.data));

                if (luar.length > 0 && luar.length === kunci.length) {
                    toast.error(String(errors[luar[0]]));
                }
            },
        });
    };

    return { ...form, errors: form.errors as Errors<T>, submit };
}
