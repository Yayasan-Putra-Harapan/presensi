/** Lapisan peta dasar untuk Leaflet (editor area & presensi). */
export const TILE = {
    satelit: {
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        attribution: 'Tiles &copy; Esri',
    },
    peta: {
        url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    },
} as const;

export type LapisanPeta = keyof typeof TILE;

/** Titik tengah peta bila belum ada poligon (config presensi.peta). */
export type TitikTengah = { lat: number; lng: number; zoom: number };
