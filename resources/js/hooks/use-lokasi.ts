import { useCallback, useEffect, useRef, useState } from 'react';

export type Lokasi = {
    lat: number;
    lng: number;
    /** coords.accuracy, meter */
    akurasi: number;
    /** GeolocationPosition.timestamp (ms) */
    waktu: number;
};

export type KeadaanLokasi =
    | { jenis: 'diam' }
    | { jenis: 'mencari' }
    | { jenis: 'siap'; lokasi: Lokasi }
    | { jenis: 'galat'; pesan: string; panduan?: string };

function galat(err: GeolocationPositionError): KeadaanLokasi {
    switch (err.code) {
        case err.PERMISSION_DENIED:
            return {
                jenis: 'galat',
                pesan: 'Akses lokasi ditolak browser.',
                panduan:
                    'Izinkan lokasi untuk situs ini: di Chrome Android ketuk ikon di kiri alamat situs → Izin → Lokasi → Izinkan, lalu muat ulang halaman.',
            };
        case err.POSITION_UNAVAILABLE:
            return {
                jenis: 'galat',
                pesan: 'Lokasi tidak tersedia.',
                panduan:
                    'Aktifkan GPS/Lokasi di HP (mode akurasi tinggi), lalu coba lagi.',
            };
        default:
            return {
                jenis: 'galat',
                pesan: 'GPS terlalu lama merespons.',
                panduan: 'Pindah ke area terbuka, lalu ambil ulang lokasi.',
            };
    }
}

/**
 * Ambil posisi GPS untuk presensi (PLAN 4.3). `maximumAge: 0` WAJIB: posisi dari cache membuat
 * koordinat identik antarhari (variansi palsu 0 → dikira fake GPS oleh model).
 */
export function useLokasi() {
    const [keadaan, setKeadaan] = useState<KeadaanLokasi>({ jenis: 'diam' });
    const hidup = useRef(true);

    useEffect(() => {
        hidup.current = true;
        return () => {
            hidup.current = false;
        };
    }, []);

    const ambil = useCallback(() => {
        if (!window.isSecureContext) {
            setKeadaan({
                jenis: 'galat',
                pesan: 'Presensi harus dibuka lewat https://',
                panduan:
                    'Browser hanya memberi lokasi di alamat https (atau localhost). Hubungi admin bila alamatnya masih http.',
            });
            return;
        }
        if (!('geolocation' in navigator)) {
            setKeadaan({
                jenis: 'galat',
                pesan: 'Browser ini tidak mendukung lokasi.',
                panduan: 'Gunakan Chrome atau browser bawaan HP versi terbaru.',
            });
            return;
        }

        setKeadaan({ jenis: 'mencari' });
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                if (!hidup.current) return;
                setKeadaan({
                    jenis: 'siap',
                    lokasi: {
                        lat: pos.coords.latitude,
                        lng: pos.coords.longitude,
                        akurasi: pos.coords.accuracy,
                        waktu: pos.timestamp,
                    },
                });
            },
            (err) => {
                if (hidup.current) setKeadaan(galat(err));
            },
            { enableHighAccuracy: true, timeout: 20_000, maximumAge: 0 },
        );
    }, []);

    return { keadaan, ambil };
}
