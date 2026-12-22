export type RoleValue = 'admin' | 'sdm';

export type PeranValue =
    'admin' | 'sdm' | 'pimpinan' | 'penyetuju' | 'kepala_unit' | 'pegawai';

/** Hak akses menu, dihitung backend (Gate). Cakupan data tetap diperiksa server. */
export type Can = {
    /** Pegawai yang wajib presensi: Presensi Saya, Izin & Cuti, Koreksi. */
    presensi: boolean;
    pantau: boolean;
    persetujuan: boolean;
    koreksiLangsung: boolean;
    kelolaPengaturan: boolean;
    lihatJamKerja: boolean;
    lihatPenyetuju: boolean;
    /** Deteksi anomali (fake GPS, titip absen): admin & sdm. */
    deteksi: boolean;
    lihatGedung: boolean;
    lihatPengguna: boolean;
    kelolaPengguna: boolean;
};

/** Akun yang sedang login (AkunResource). */
export type User = {
    id: number;
    name: string;
    /** Hanya akun lokal (admin). */
    email: string | null;
    role: RoleValue | null;
    role_label: string | null;
    peran: PeranValue[];
    peran_label: string[];
    kategori: 'guru' | 'karyawan' | null;
    kategori_label: string | null;
    nomor_induk: string | null;
    unit: { id: number; kode: string; nama: string } | null;
    /** master = pegawai Master Data; lokal = akun admin. */
    sumber: SumberData;
    terkunci: string[];
    can: Can;
};

export type SumberData = 'master' | 'lokal';
