import type { AreaSesi, Kehadiran } from './presensi';

/** Deteksi anomali presensi (DataDeteksi.php). */
export type LabelDeteksi = 'normal' | 'anomali' | 'data_kurang';
export type HasilTinjauan = 'terkonfirmasi' | 'bukan_anomali';
export type JenisDeteksi = 'fake_gps' | 'titip_absen';

export type PenggunaDeteksi = {
    id: number;
    name: string;
    nomor_induk: string | null;
    unit: string | null;
    kategori: string | null;
};

export type RiwayatDeteksi = {
    id: number;
    jenis: JenisDeteksi;
    jenis_label: string;
    minggu_mulai: string;
    minggu_label: string;
    status: 'berjalan' | 'sukses' | 'gagal';
    status_label: string;
    pemicu: string;
    dipicu_oleh: string | null;
    jumlah_presensi: number;
    jumlah_diproses: number;
    jumlah_anomali: number;
    jumlah_data_kurang: number;
    model_versi: string | null;
    pesan: string | null;
    mulai_at: string;
    durasi_ms: number | null;
};

export type StatusMingguDeteksi = Record<JenisDeteksi, RiwayatDeteksi | null>;

export type BarisAnomali = {
    id: number;
    user: PenggunaDeteksi;
    jumlah_presensi: number;
    var_lat: number;
    var_lon: number;
    f_lat: number;
    f_lon: number;
    simpangan_m: number | null;
    skor: number | null;
    ambang: number | null;
    label: LabelDeteksi;
    label_label: string;
    perlu_ditinjau: boolean;
    tinjauan: HasilTinjauan | null;
    tinjauan_label: string | null;
};

export type DataAnomali = {
    minggu: string;
    minggu_label: string;
    ringkasan: {
        diproses: number;
        anomali: number;
        data_kurang: number;
        perlu_ditinjau: number;
        sudah_ditinjau: number;
    };
    ambang: number | null;
    model_versi: string | null;
    baris: BarisAnomali[];
    status: StatusMingguDeteksi;
};

export type StatusMl = {
    url: string;
    sehat: { model_siap: boolean; model_versi: string | null } | null;
};

export type PresensiDeteksi = {
    id: number;
    tanggal: string;
    waktu: string;
    sesi: string;
    gedung: string | null;
    latitude: number;
    longitude: number;
    akurasi: number | null;
    status: Kehadiran;
    status_label: string;
    user_agent: string | null;
};

export type TitikRiwayatAnomali = {
    id: number;
    minggu_mulai: string;
    minggu_label: string;
    f_lat: number;
    f_lon: number;
    simpangan_m: number | null;
    skor: number | null;
    ambang: number | null;
    label: LabelDeteksi;
};

export type DetailAnomali = {
    deteksi: BarisAnomali & {
        minggu_mulai: string;
        minggu_label: string;
        eps: number | null;
        model_versi: string;
        catatan_tinjauan: string | null;
        peninjau: string | null;
        ditinjau_at: string | null;
    };
    presensi: PresensiDeteksi[];
    area: AreaSesi[];
    riwayat: TitikRiwayatAnomali[];
};

export type PihakTitipAbsen = PenggunaDeteksi & { waktu: string; sesi: string };

export type BarisTitipAbsen = {
    id: number;
    tanggal: string;
    a: PihakTitipAbsen;
    b: PihakTitipAbsen;
    gedung: string | null;
    jarak_meter: number;
    selisih_detik: number;
    frekuensi: number;
    tinjauan: HasilTinjauan | null;
    tinjauan_label: string | null;
};

export type DataTitipAbsen = {
    minggu: string;
    minggu_label: string;
    aturan: { jarak_meter: number; selisih_detik: number };
    ringkasan: {
        indikasi: number;
        pasangan: number;
        berulang: number;
        sudah_ditinjau: number;
    };
    baris: BarisTitipAbsen[];
    status: StatusMingguDeteksi;
};

export type DetailTitipAbsen = {
    indikasi: BarisTitipAbsen & {
        catatan_tinjauan: string | null;
        peninjau: string | null;
        ditinjau_at: string | null;
    };
    presensi: [PresensiDeteksi, PresensiDeteksi];
    area: AreaSesi[];
    kejadian_pasangan: {
        id: number;
        tanggal: string;
        jarak_meter: number;
        selisih_detik: number;
        tinjauan: HasilTinjauan | null;
        ini: boolean;
    }[];
};
