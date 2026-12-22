import type { Page } from '@inertiajs/core';
import AppLayout from '@/Layouts/app-layout';
import SettingsLayout from '@/Layouts/settings/layout';
import { rute } from '@/lib/rute';
import type { BreadcrumbItem } from '@/types';

/**
 * Breadcrumb per halaman (nama komponen Inertia, sama dengan Inertia::render di controller).
 * Layout dipasang otomatis oleh createInertiaApp dan tetap hidup saat pindah halaman
 * (sidebar tidak dirender ulang).
 */
function jejak(nama: string): BreadcrumbItem[] {
    const dasbor = { title: 'Dasbor', href: rute.dasbor };

    const peta: Record<string, BreadcrumbItem[]> = {
        Dasbor: [],
        'Presensi/Index': [{ title: 'Presensi Saya', href: rute.presensi }],
        'Kepegawaian/Izin': [{ title: 'Izin & Cuti', href: rute.izin }],
        'Kepegawaian/Koreksi': [{ title: 'Koreksi', href: rute.koreksi }],
        'Kepegawaian/Pantau': [{ title: 'Pantau', href: rute.pantau }],
        'Kepegawaian/Persetujuan': [
            { title: 'Persetujuan', href: rute.persetujuan },
        ],
        'Kepegawaian/Rekap': [{ title: 'Rekap', href: rute.rekap }],
        'Kepegawaian/KuotaCuti': [
            { title: 'Kuota Cuti', href: rute.kuotaCuti },
        ],
        'Deteksi/Anomali': [{ title: 'Anomali GPS', href: rute.anomali }],
        'Deteksi/AnomaliDetail': [
            { title: 'Anomali GPS', href: rute.anomali },
            { title: 'Rincian', href: rute.anomali },
        ],
        'Deteksi/TitipAbsen': [{ title: 'Titip Absen', href: rute.titipAbsen }],
        'Deteksi/TitipAbsenDetail': [
            { title: 'Titip Absen', href: rute.titipAbsen },
            { title: 'Rincian', href: rute.titipAbsen },
        ],
        'Deteksi/Riwayat': [
            { title: 'Riwayat Deteksi', href: rute.riwayatDeteksi },
        ],
        'Pengaturan/JamKerja': [{ title: 'Jam Kerja', href: rute.jamKerja }],
        'Pengaturan/HariLibur': [{ title: 'Hari Libur', href: rute.hariLibur }],
        'Pengaturan/Penyetuju': [{ title: 'Penyetuju', href: rute.penyetuju }],
        'Pengaturan/JenisCuti': [{ title: 'Jenis Cuti', href: rute.jenisCuti }],
        'Master/Gedung/Index': [{ title: 'Gedung', href: rute.gedung }],
        'Master/Pengguna': [{ title: 'Pengguna', href: rute.pengguna }],
        'Akun/Profil': [{ title: 'Profil', href: rute.profil }],
        'Akun/KataSandi': [{ title: 'Kata sandi', href: rute.kataSandi }],
        'Akun/Tampilan': [{ title: 'Tampilan', href: rute.tampilan }],
    };

    const akun = nama.startsWith('Akun/')
        ? [{ title: 'Akun', href: rute.profil }]
        : [];

    return [dasbor, ...akun, ...(peta[nama] ?? [])];
}

/** Layout bawaan setiap halaman: tamu tanpa layout, Akun/* bertingkat. */
export function layoutUntuk(nama: string, page: Page) {
    const auth = page.props.auth as { user: unknown } | undefined;
    const sudahMasuk = Boolean(auth?.user);

    if (nama === 'Auth/Login' || !sudahMasuk) {
        return null;
    }

    const aplikasi = [AppLayout, { breadcrumbs: jejak(nama) }] as const;

    return nama.startsWith('Akun/') ? [aplikasi, SettingsLayout] : aplikasi;
}
