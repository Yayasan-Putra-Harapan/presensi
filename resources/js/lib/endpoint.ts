import type { Method, UrlMethodPair } from '@inertiajs/core';
import { ke } from '@/lib/rute';
import type { ParameterRute } from '@/lib/rute';

/**
 * Aksi tulis antarmuka web (routes/web.php): pasangan metode + URL yang langsung diterima
 * `useForm().submit()` Inertia. Data halaman tidak diambil lewat sini, melainkan dari props.
 */
export type Endpoint = UrlMethodPair;

const e = (
    method: Method,
    nama: string,
    parameter?: ParameterRute,
): Endpoint => ({
    method,
    url: ke(nama, parameter),
});

export type AksiPengajuan = 'batalkan' | 'setujui' | 'tolak';

export const endpoint = {
    auth: {
        login: () => e('post', 'login.store'),
        logout: () => e('post', 'logout'),
        profil: () => e('put', 'profil.update'),
        password: () => e('put', 'kata-sandi.update'),
    },

    /** Presensi GPS milik sendiri. */
    presensi: {
        store: () => e('post', 'presensi.store'),
    },
    /** Izin, sakit, cuti, dinas luar. Ubah memakai POST karena bisa membawa berkas bukti. */
    izin: {
        store: () => e('post', 'izin.store'),
        update: (id: number) => e('post', 'izin.update', id),
        proses: (id: number, aksi: AksiPengajuan) =>
            e('patch', 'izin.proses', { izin: id, aksi }),
        dinas: () => e('post', 'izin.dinas'),
        persingkat: (id: number) => e('patch', 'izin.persingkat', id),
        hitungUlang: (id: number) => e('post', 'izin.hitung-ulang', id),
    },
    koreksi: {
        store: () => e('post', 'koreksi.store'),
        proses: (id: number, aksi: AksiPengajuan) =>
            e('patch', 'koreksi.proses', { pengajuan: id, aksi }),
        /** Koreksi langsung oleh petugas (buat/ganti). */
        langsung: () => e('put', 'pantau.koreksi'),
        hapusLangsung: (id: number) =>
            e('delete', 'pantau.koreksi.destroy', id),
    },
    kuotaCuti: {
        penyesuaian: () => e('post', 'kuota-cuti.penyesuaian'),
    },

    jamKerja: {
        store: () => e('post', 'jam-kerja.store'),
        update: (id: number) => e('put', 'jam-kerja.update', id),
        ganti: (id: number) => e('post', 'jam-kerja.ganti', id),
        destroy: (id: number) => e('delete', 'jam-kerja.destroy', id),
    },
    hariLibur: {
        store: () => e('post', 'hari-libur.store'),
        update: (id: number) => e('put', 'hari-libur.update', id),
        destroy: (id: number) => e('delete', 'hari-libur.destroy', id),
    },
    penyetuju: {
        store: () => e('post', 'penyetuju.store'),
        destroy: (id: number) => e('delete', 'penyetuju.destroy', id),
    },
    jenisCuti: {
        store: () => e('post', 'jenis-cuti.store'),
        update: (id: number) => e('put', 'jenis-cuti.update', id),
        destroy: (id: number) => e('delete', 'jenis-cuti.destroy', id),
    },

    pengguna: {
        store: () => e('post', 'pengguna.store'),
        update: (id: number) => e('put', 'pengguna.update', id),
        destroy: (id: number) => e('delete', 'pengguna.destroy', id),
        riwayatUnit: (pengguna: number, riwayat: number) =>
            e('put', 'pengguna.riwayat-unit.update', { pengguna, riwayat }),
    },
    /** Deteksi anomali: jalankan batch satu minggu & tinjauan admin. */
    deteksi: {
        jalankan: () => e('post', 'deteksi.jalankan'),
        tinjauAnomali: (id: number) => e('put', 'deteksi.anomali.tinjau', id),
        tinjauTitipAbsen: (id: number) =>
            e('put', 'deteksi.titip-absen.tinjau', id),
    },
    /** Sinkronisasi tabel cermin dari Master Data (admin). */
    sinkronisasi: {
        jalankan: () => e('post', 'sinkronisasi.store'),
    },
};
