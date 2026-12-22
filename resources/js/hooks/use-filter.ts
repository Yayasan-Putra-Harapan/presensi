import { router, usePage } from '@inertiajs/react';

/**
 * Filter daftar disimpan di query string URL (bisa di-bookmark & dibagikan). Server membaca
 * query yang sama lalu mengirim data lewat props. Mengubah filter mengembalikan paginasi ke halaman 1.
 */
export function useFilter<T extends Record<string, string>>(bawaan: T) {
    const { url } = usePage();
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);

    const filter = Object.fromEntries(
        Object.entries(bawaan).map(([k, v]) => [k, params.get(k) ?? v]),
    ) as T;

    const halaman = Number(params.get('page') ?? '1') || 1;

    const kunjungi = (baru: URLSearchParams, gantiRiwayat: boolean) => {
        router.get(path, Object.fromEntries(baru), {
            preserveState: true,
            preserveScroll: gantiRiwayat,
            replace: gantiRiwayat,
        });
    };

    const terapkan = (perubahan: Partial<T>) => {
        const baru = new URLSearchParams(params);

        Object.entries(perubahan).forEach(([k, v]) => {
            if (v === undefined || v === '' || v === bawaan[k]) {
                baru.delete(k);
            } else {
                baru.set(k, v);
            }
        });
        baru.delete('page');

        kunjungi(baru, true);
    };

    const keHalaman = (n: number) => {
        const baru = new URLSearchParams(params);

        if (n <= 1) {
            baru.delete('page');
        } else {
            baru.set('page', String(n));
        }

        kunjungi(baru, false);
        window.scrollTo({ top: 0 });
    };

    return { filter, halaman, terapkan, keHalaman };
}
