import type { Opsi } from './models';
import type {
    JenisIzin,
    Kehadiran,
    RingkasanKehadiran,
    SelKehadiran,
    StatusPengajuan,
} from './presensi';

/** Izin/sakit/cuti/dinas luar (LayananIzinPegawai::ringkas). */
export type Izin = {
    id: number;
    jenis: JenisIzin;
    jenis_label: string;
    jenis_cuti_id: number | null;
    jenis_cuti: string | null;
    mulai: string;
    selesai: string;
    tanggal_mulai: string;
    tanggal_selesai: string;
    jam_mulai: string | null;
    jam_selesai: string | null;
    rentang: string;
    jumlah_hari: number | null;
    alasan: string;
    ada_bukti: boolean;
    status: StatusPengajuan;
    status_label: string;
    massal: boolean;
    dibuat_oleh: string | null;
    diproses_oleh: string | null;
    diproses_at: string | null;
    catatan_proses: string | null;
    diajukan_at: string | null;
    /** Nama penyetuju yang berlaku (hanya saat diajukan). */
    penyetuju?: string[];
};

/** Jenis cuti yang bisa diajukan pegawai (SumberKuotaCuti::jenisUntuk). */
export type JenisCutiPegawai = {
    id: number;
    kode: string;
    nama: string;
    jatah: number | null;
    jatah_per: 'periode' | 'pengajuan';
    satuan: 'hari_kerja' | 'hari_kalender';
    satuan_label: string;
    wajib_bukti: boolean;
    berhak: boolean;
    alasan: string | null;
    keterangan: string | null;
};

/** Kuota satu jenis cuti berkuota pada satu periode (SumberKuotaCuti::ringkasan). */
export type KuotaCuti = {
    jenis_cuti_id: number;
    kode: string;
    nama: string;
    periode: number;
    periode_label: string;
    berhak: boolean;
    alasan: string | null;
    jatah_dasar: number;
    penyesuaian: number;
    jatah: number;
    terpakai: number;
    menunggu: number;
    sisa: number;
};

export type Penyesuaian = {
    id: number;
    jenis: string;
    periode: number;
    periode_label: string;
    jumlah: number;
    alasan: string;
    oleh: string | null;
    waktu: string | null;
};

/** Pengajuan koreksi (LayananPengajuanKoreksi::ringkas). */
export type PengajuanKoreksi = {
    id: number;
    tanggal: string;
    tanggal_label: string;
    sesi: string;
    jenis_sesi: string;
    jam_klaim: string | null;
    alasan: string;
    ada_bukti: boolean;
    status: StatusPengajuan;
    status_label: string;
    diproses_oleh: string | null;
    diproses_at: string | null;
    catatan_proses: string | null;
    diajukan_at: string | null;
    penyetuju?: string[];
};

export type Pemohon = {
    id: number;
    name: string;
    nomor_induk: string | null;
    unit?: string | null;
};

export type TingkatPenyetuju =
    'ditunjuk' | 'kepala_sekolah' | 'cadangan' | 'pengelola';

export type RiwayatPersetujuan =
    | (Izin & { tipe: 'izin'; pemohon: Pemohon })
    | (PengajuanKoreksi & { tipe: 'koreksi'; pemohon: Pemohon });

/** Kotak Persetujuan (LayananPersetujuan::kotak). */
export type KotakPersetujuan = {
    izin: (Izin & {
        pemohon: Pemohon;
        tingkat: TingkatPenyetuju;
        kuota?: KuotaCuti | null;
    })[];
    koreksi: (PengajuanKoreksi & {
        pemohon: Pemohon;
        tingkat: TingkatPenyetuju;
    })[];
    riwayat: RiwayatPersetujuan[];
};

/** Pantau satu tanggal (PantauPresensi::data). */
export type DataPantau = {
    tanggal: string;
    tanggal_label: string;
    hari_ini: boolean;
    unit_id: number | null;
    opsi_unit: Opsi[];
    libur: { keterangan: string; unit: string }[];
    ringkasan: {
        total: number;
        hadir: number;
        datang: Record<Kehadiran, number>;
        pulang: Record<Kehadiran, number>;
    };
    baris: {
        user: {
            id: number;
            name: string;
            nomor_induk: string | null;
            kategori: string;
        };
        unit: string | null;
        datang: SelKehadiran | null;
        pulang: SelKehadiran | null;
        boleh_koreksi: boolean;
    }[];
    status_koreksi: Opsi[];
    batas_koreksi: string | null;
};

/** Sel ringkas matriks rekap. */
export type SelRekap = {
    sesi_id: number;
    status: Kehadiran;
    jam: string | null;
    menit: number;
    manual: boolean;
    berizin: boolean;
    izin: string | null;
    menunggu: boolean;
};

export type DataRekap = {
    dari: string;
    sampai: string;
    label: string;
    unit_id: number | null;
    opsi_unit: Opsi[];
    tanggal: {
        tanggal: string;
        tgl: string;
        hari: string;
        akhir_pekan: boolean;
        libur: string | null;
    }[];
    baris: {
        user: {
            id: number;
            name: string;
            nomor_induk: string | null;
            kategori: string | null;
            status_kepegawaian: string | null;
        };
        unit: string | null;
        ringkasan: RingkasanKehadiran;
        harian: Record<
            string,
            { datang: SelRekap | null; pulang: SelRekap | null }
        >;
    }[];
    total: Omit<RingkasanKehadiran, 'jumlah'>;
};

export type DataKuotaCuti = {
    periode: number;
    periode_label: string;
    opsi_periode: Opsi[];
    jenis: { id: number; nama: string; jatah: number | null }[];
    baris: {
        user: {
            id: number;
            name: string;
            nomor_induk: string | null;
            status_kepegawaian: string | null;
        };
        unit: string | null;
        kuota: Record<string, KuotaCuti>;
    }[];
    opsi_unit: Opsi[];
    unit_id: number | null;
};

/** Jam kerja (SesiPresensiResource). */
export type JamKerja = {
    id: number;
    nama: string;
    jenis: 'datang' | 'pulang';
    jenis_label: string;
    kategori: string[];
    kategori_label: string;
    hari: number[];
    hari_label: string;
    jam_mulai: string;
    jam_selesai: string;
    batas_tepat_waktu: string | null;
    berlaku_mulai: string | null;
    berlaku_sampai: string | null;
    masa: 'berlaku' | 'lampau' | 'nanti';
    keterangan: string | null;
    is_active: boolean;
    unit: { id: number; kode: string }[];
    gedung: {
        id: number;
        kode: string;
        nama: string;
        unit_id: number | null;
        punya_area: boolean;
        bisa_dipakai: boolean;
    }[];
    presensi_count?: number;
    hari_ini: string | null;
    hari_ini_label: string | null;
};

export type OpsiGedung = Opsi & {
    kode: string;
    unit_id: number | null;
    unit: string | null;
    punya_area: boolean;
    is_active: boolean;
    bisa_dipakai: boolean;
};

export type HariLiburItem = {
    id: number;
    mulai: string;
    selesai: string;
    keterangan: string;
    unit_ids: string[];
    unit_label: string;
    lewat: boolean;
};

export type JenisCutiItem = {
    id: number;
    kode: string;
    nama: string;
    jatah: number | null;
    jatah_per: 'periode' | 'pengajuan';
    jatah_per_label: string;
    satuan: 'hari_kerja' | 'hari_kalender';
    satuan_label: string;
    masa_kerja_min_bulan: number;
    status_kepegawaian: string[];
    wajib_bukti: boolean;
    is_active: boolean;
    urutan: number;
    keterangan: string | null;
    berkuota: boolean;
};

export type PenyetujuPerUnit = {
    unit: { id: number; kode: string; nama: string };
    penyetuju: {
        id: number;
        user_id: number;
        name: string;
        nomor_induk: string | null;
        is_active: boolean;
        keterangan: string | null;
    }[];
    kepala_sekolah: { id: number; name: string }[];
    memakai_bawaan: boolean;
};

export type Gedung = {
    id: number;
    kode: string;
    nama: string;
    unit: { id: number; kode: string; nama: string } | null;
    is_active: boolean;
    master_bangunan_id: number;
    master_area_url: string;
    synced_at: string | null;
    poligon: [number, number][];
    punya_area: boolean;
    bisa_dipakai: boolean;
    jumlah_titik: number;
    sesi_count?: number;
};

export type Pengguna = {
    id: number;
    name: string;
    email: string | null;
    nomor_induk: string | null;
    role: 'admin' | 'sdm' | null;
    role_label: string | null;
    kategori: string | null;
    kategori_label: string | null;
    unit: { id: number; kode: string; nama: string } | null;
    peran_master: string[];
    peran_master_label: string[];
    kepala_unit: boolean;
    pimpinan: boolean;
    status_kepegawaian: string | null;
    tanggal_masuk: string | null;
    wajib_presensi: boolean;
    is_active: boolean;
    sumber: 'master' | 'lokal';
    master_karyawan_id: number | null;
    status_master: string | null;
    status_master_label: string | null;
    synced_at: string | null;
    terkunci: string[];
};

export type RiwayatUnit = {
    id: number;
    unit: string;
    unit_nama: string;
    kategori: string;
    kategori_label: string;
    mulai: string;
    selesai: string | null;
    sumber: string;
    sumber_label: string;
    keterangan: string | null;
};
