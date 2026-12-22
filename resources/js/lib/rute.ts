/**
 * Alamat halaman (dipakai <Link href>), dibuat dari nama route Laravel lewat Ziggy
 * (lihat routes/web.php). Semua alamat relatif agar bisa dibandingkan dengan URL halaman.
 */

export type ParameterRute = Record<string, string | number> | string | number;

/** URL relatif dari nama route Laravel. */
export function ke(nama: string, parameter?: ParameterRute): string {
    if (parameter === undefined) {
        return route(nama, undefined, false);
    }

    return typeof parameter === 'object'
        ? route(nama, parameter, false)
        : route(nama, parameter, false);
}

export const rute = {
    get login() {
        return ke('login');
    },
    get dasbor() {
        return ke('dasbor');
    },

    get presensi() {
        return ke('presensi.index');
    },
    get izin() {
        return ke('izin.index');
    },
    buktiIzin: (id: number) => ke('izin.bukti', id),
    get koreksi() {
        return ke('koreksi.index');
    },
    buktiKoreksi: (id: number) => ke('koreksi.bukti', id),

    get pantau() {
        return ke('pantau.index');
    },
    get persetujuan() {
        return ke('persetujuan.index');
    },
    get rekap() {
        return ke('rekap.index');
    },
    get eksporRekap() {
        return ke('rekap.ekspor');
    },
    get kuotaCuti() {
        return ke('kuota-cuti.index');
    },
    get eksporKuotaCuti() {
        return ke('kuota-cuti.ekspor');
    },

    get jamKerja() {
        return ke('jam-kerja.index');
    },
    get hariLibur() {
        return ke('hari-libur.index');
    },
    get penyetuju() {
        return ke('penyetuju.index');
    },
    get jenisCuti() {
        return ke('jenis-cuti.index');
    },
    get anomali() {
        return ke('deteksi.anomali.index');
    },
    detailAnomali: (id: number) => ke('deteksi.anomali.show', id),
    get titipAbsen() {
        return ke('deteksi.titip-absen.index');
    },
    detailTitipAbsen: (id: number) => ke('deteksi.titip-absen.show', id),
    get riwayatDeteksi() {
        return ke('deteksi.riwayat');
    },

    get gedung() {
        return ke('gedung.index');
    },
    get pengguna() {
        return ke('pengguna.index');
    },

    get profil() {
        return ke('profil.edit');
    },
    get kataSandi() {
        return ke('kata-sandi.edit');
    },
    get tampilan() {
        return ke('tampilan');
    },
};
