import { usePage } from '@inertiajs/react';
import type { Referensi, User } from '@/types';

/** Akun yang login; null di halaman tamu (login). */
export function useAkunAtauNull(): User | null {
    // Props bersama bisa absen di respons galat yang tidak melewati middleware web.
    return usePage().props.auth?.user ?? null;
}

/** Akun yang login; hanya dipakai di halaman yang sudah dijaga middleware `auth`. */
export function useAkun(): User {
    const user = useAkunAtauNull();

    if (user === null) {
        throw new Error('Halaman ini membutuhkan pengguna yang sudah masuk.');
    }

    return user;
}

/** Nilai enum untuk isian pilihan (props bersama, dikirim sekali per sesi). */
export function useReferensi(): Referensi | undefined {
    return usePage().props.referensi;
}
