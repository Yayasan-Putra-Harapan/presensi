/** Isi <Select> / pencarian dari server ({value, label}). */
export type Opsi = {
    value: string;
    label: string;
};

/** Informasi halaman pada respons berpaginasi Laravel. */
export type MetaHalaman = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** Respons daftar berpaginasi dari Laravel API Resource collection. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: MetaHalaman;
};

/** Respons daftar tanpa paginasi: {"data": [...]}. */
export type Daftar<T> = { data: T[] };

/** Respons resource tunggal: {"data": {...}}. */
export type Tunggal<T> = { data: T };

/** Respons aksi yang mengubah data: {"message": "...", "data"?: {...}}. */
export type HasilAksi<T = unknown> = { message: string; data?: T };

/** GET /referensi: daftar nilai tetap (enum) untuk isian pilihan. */
export type Referensi = {
    role: Opsi[];
    /** Hari ISO-8601: value "1" = Senin ... "7" = Minggu. */
    hari: (Opsi & { singkat: string })[];
    jenisSesi: Opsi[];
    kategoriPegawai: Opsi[];
    keadaanSesi: Opsi[];
    kehadiran: Opsi[];
    statusKoreksi: Opsi[];
    jenisIzin: Opsi[];
    statusPengajuan: Opsi[];
    satuanCuti: Opsi[];
    jatahCutiPer: Opsi[];
    statusMaster: Opsi[];
    batasKoreksiHari: number;
    masterData: { webUrl: string };
};

/** Jumlah hasil satu bagian sinkronisasi (dibuat, diperbarui, dinonaktifkan, konflik, ...). */
export type RingkasanBagian = {
    jumlah: Record<string, number>;
    konflik: string[];
};

/** GET/POST /sinkronisasi (RiwayatSinkronisasiResource). */
export type RiwayatSinkronisasi = {
    id: number;
    status: 'berjalan' | 'sukses' | 'gagal';
    status_label: string;
    sumber: 'http' | 'fake';
    pemicu: string;
    pemicu_label: string;
    dipicu_oleh: { id: number; name: string } | null;
    bagian: string[];
    ringkasan: Record<string, RingkasanBagian> | null;
    pesan: string | null;
    mulai_at: string;
    selesai_at: string | null;
    durasi_detik: number | null;
};

export type InfoSinkronisasi = {
    data: RiwayatSinkronisasi[];
    meta: {
        sumber: 'http' | 'fake';
        server: string | null;
        token_terpasang: boolean;
        /** Isi database dari sumber lain (fixture vs server sungguhan). */
        bentrok: string | null;
        jadwal: string;
        berjalan: boolean;
        terakhir_sukses_at: string | null;
        jumlah: {
            unit: number;
            gedung: number;
            gedung_tanpa_area: number;
            pegawai: number;
            pegawai_nonaktif: number;
            akun_lokal: number;
        };
    };
};

/**
 * Detail pegawai dari Master Data yang tidak disalin (ProfilMasterPegawai), diambil setiap kali dibuka.
 * Dikirim sebagai deferred prop `master`.
 */
export type ProfilMaster = {
    status: 'ada' | 'lokal' | 'tidak_ditemukan' | 'gagal';
    pesan: string | null;
    data: {
        unit: string | null;
        nip: string | null;
        nuptk: string | null;
        no_hp: string | null;
        email: string | null;
        jenis_kelamin: string | null;
        tempat_lahir: string | null;
        tanggal_lahir: string | null;
        status_kepegawaian: string | null;
        tanggal_masuk: string | null;
        foto_url: string | null;
        /** Peran pegawai di Master Data, mis. ["Guru", "Kepala Sekolah"]. */
        peran: string[];
    } | null;
};
