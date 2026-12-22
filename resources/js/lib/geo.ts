import type { Titik } from '@/types';

/**
 * Salinan App\Services\Presensi\Geo untuk TAMPILAN saja (tanda "di dalam/luar area" di peta).
 * Keputusan diterima/ditolak tetap di server.
 */

const JARI_JARI_BUMI = 6_371_000;

/** Ray casting (genap-ganjil), berlaku untuk poligon cekung. */
export function titikDalamPoligon(
    lat: number,
    lng: number,
    poligon: Titik[],
): boolean {
    const n = poligon.length;
    if (n < 3) return false;

    let dalam = false;
    for (let i = 0, j = n - 1; i < n; j = i++) {
        const [yi, xi] = poligon[i];
        const [yj, xj] = poligon[j];
        const memotong =
            yi > lat !== yj > lat &&
            lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi;
        if (memotong) dalam = !dalam;
    }

    return dalam;
}

/** Jarak terdekat (meter) titik ke tepi poligon; 0 bila di dalam. */
export function jarakKePoligon(
    lat: number,
    lng: number,
    poligon: Titik[],
): number {
    if (poligon.length === 0) return Infinity;
    if (titikDalamPoligon(lat, lng, poligon)) return 0;

    const mLat = (Math.PI * JARI_JARI_BUMI) / 180;
    const mLng = mLat * Math.cos((lat * Math.PI) / 180);
    const lokal = ([la, ln]: Titik) => [(ln - lng) * mLng, (la - lat) * mLat];

    let terdekat = Infinity;
    for (let i = 0, j = poligon.length - 1; i < poligon.length; j = i++) {
        const [ax, ay] = lokal(poligon[j]);
        const [bx, by] = lokal(poligon[i]);
        const dx = bx - ax;
        const dy = by - ay;
        const p2 = dx * dx + dy * dy;
        const t =
            p2 > 0 ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / p2)) : 0;
        terdekat = Math.min(terdekat, Math.hypot(ax + t * dx, ay + t * dy));
    }

    return terdekat;
}

/** "40 m" / "1,2 km". */
export function formatJarak(meter: number): string {
    return meter >= 1000
        ? `${(meter / 1000).toFixed(1).replace('.', ',')} km`
        : `${Math.max(1, Math.round(meter))} m`;
}
