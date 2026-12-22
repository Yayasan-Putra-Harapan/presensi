/** Titik [lat, lng] (urutan Leaflet), sama dengan kolom gedung.poligon. */
export type Titik = [number, number];

/** Status kehadiran satu sesi (App\Enums\Kehadiran). */
export type Kehadiran =
    | 'tepat_waktu'
    | 'terlambat'
    | 'hadir'
    | 'dinas_luar'
    | 'izin'
    | 'sakit'
    | 'cuti'
    | 'alpa'
    | 'belum';

export type KeadaanSesi = 'belum_dibuka' | 'dibuka' | 'ditutup';

export type JenisSesi = 'datang' | 'pulang';

/** Gedung berpoligon yang sah untuk presensi sesi. */
export type AreaSesi = { id: number; nama: string; poligon: Titik[] };

/** Kartu Datang/Pulang hari ini (LayananPresensi::hariIni). */
export type KartuSesi = {
    id: number;
    nama: string;
    jenis: JenisSesi;
    jenis_label: string;
    keterangan: string | null;
    jam_mulai: string;
    jam_selesai: string;
    batas_tepat_waktu: string | null;
    lokasi: string[];
    area: AreaSesi[];
    keadaan: KeadaanSesi;
    keadaan_label: string;
    status: Kehadiran;
    status_label: string;
    menit_terlambat: number;
    berizin: boolean;
    manual: boolean;
    presensi: {
        id: number;
        waktu: string;
        status: Kehadiran;
        status_label: string;
        gedung: string | null;
        akurasi: number | null;
    } | null;
    /** Izin yang menutupi sesi ini, atau pengajuan yang menunggu (lihat menunggu_izin). */
    izin: {
        id: number;
        jenis: JenisIzin;
        jenis_label: string;
        status: StatusPengajuan;
        status_label: string;
        rentang: string;
    } | null;
    menunggu_izin: boolean;
    bisa_presensi: boolean;
    tanpa_area: boolean;
};

export type HariIni = {
    tanggal: string;
    label: string;
    unit: { id: number; kode: string; nama: string } | null;
    libur: string | null;
    /** Penjelasan bila tidak ada kartu (belum masuk kerja, tanpa jam kerja, ...). */
    catatan: string | null;
    kartu: KartuSesi[];
};

/** Satu sel (pegawai, sesi, tanggal): riwayat, pantau (LayananPresensi::sel). */
export type SelKehadiran = {
    sesi_id: number;
    sesi: string;
    jendela: string;
    status: Kehadiran;
    status_label: string;
    jam: string | null;
    menit_terlambat: number;
    berizin: boolean;
    sumber: 'gps' | 'manual' | 'izin' | '-';
    manual: boolean;
    alasan_koreksi: string | null;
    dikoreksi_oleh: string | null;
    izin: string | null;
    izin_id: number | null;
    menunggu_izin: boolean;
    menunggu_koreksi: boolean;
    gedung: string | null;
    akurasi: number | null;
    /** Hanya di riwayat pegawai sendiri. */
    bisa_ajukan_koreksi?: boolean;
};

/** Ringkasan kehadiran (StatusKehadiran::ringkas), PLAN 5.3. */
export type RingkasanKehadiran = {
    jumlah?: Record<Kehadiran, number>;
    hari_wajib: number;
    hadir: number;
    tepat_waktu: number;
    terlambat: number;
    menit_terlambat: number;
    hadir_tanpa_batas?: number;
    dinas_luar: number;
    izin: number;
    sakit: number;
    cuti: number;
    alpa: number;
    belum: number;
    pulang_tidak_tercatat: number;
    koreksi_manual: number;
    persen: number | null;
};

/** Riwayat satu bulan (LayananPresensi::riwayat). */
export type RiwayatPresensi = {
    bulan: string;
    label: string;
    sebelumnya: string | null;
    berikutnya: string | null;
    hari: {
        tanggal: string;
        label: string;
        datang: SelKehadiran | null;
        pulang: SelKehadiran | null;
    }[];
    ringkasan: RingkasanKehadiran;
};

export type JenisIzin = 'sakit' | 'izin' | 'cuti' | 'dinas_luar';

export type StatusPengajuan =
    'diajukan' | 'disetujui' | 'ditolak' | 'dibatalkan';
