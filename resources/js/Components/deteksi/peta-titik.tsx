import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import {
    CircleMarker,
    MapContainer,
    Polygon,
    TileLayer,
    Tooltip,
    useMap,
} from 'react-leaflet';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { TILE } from '@/lib/peta';
import type { LapisanPeta, TitikTengah } from '@/lib/peta';
import type { AreaSesi, Titik } from '@/types';

export type TitikPeta = {
    id: number;
    lat: number;
    lng: number;
    /** 0 = seri pertama, 1 = seri kedua (warna grafik deteksi). */
    seri: 0 | 1;
    keterangan: string;
};

function PasBatas({ titik }: { titik: Titik[] }) {
    const map = useMap();
    const kunci = JSON.stringify(titik);

    useEffect(() => {
        const semua = JSON.parse(kunci) as Titik[];
        if (semua.length === 1) {
            map.setView(semua[0], 20);
        } else if (semua.length > 1) {
            map.fitBounds(L.latLngBounds(semua), {
                padding: [28, 28],
                maxZoom: 20,
            });
        }
    }, [map, kunci]);

    return null;
}

/**
 * Peta titik-titik presensi (deteksi anomali): poligon gedung + tiap presensi sebagai penanda. Titik
 * yang persis sama menumpuk jadi satu; jumlahnya tetap terbaca di tabel presensi di sebelahnya.
 */
export default function PetaTitik({
    area,
    titik,
    tengah,
}: {
    area: AreaSesi[];
    titik: TitikPeta[];
    tengah: TitikTengah;
}) {
    const [lapisan, setLapisan] = useState<LapisanPeta>('satelit');
    const batas: Titik[] = [
        ...area.flatMap((a) => a.poligon),
        ...titik.map((t) => [t.lat, t.lng] as Titik),
    ];

    return (
        <div className="relative size-full">
            <MapContainer
                center={[tengah.lat, tengah.lng]}
                zoom={tengah.zoom}
                maxZoom={22}
                scrollWheelZoom={false}
                className="size-full"
            >
                <TileLayer
                    key={lapisan}
                    url={TILE[lapisan].url}
                    attribution={TILE[lapisan].attribution}
                    maxNativeZoom={19}
                    maxZoom={22}
                />
                {area.map((a) => (
                    <Polygon
                        key={a.id}
                        positions={a.poligon}
                        pathOptions={{
                            color: '#2563eb',
                            weight: 2,
                            fillOpacity: 0.1,
                        }}
                    >
                        <Tooltip sticky>{a.nama}</Tooltip>
                    </Polygon>
                ))}
                {titik.map((t) => (
                    <CircleMarker
                        key={t.id}
                        center={[t.lat, t.lng]}
                        radius={6}
                        pathOptions={{
                            color: '#ffffff',
                            weight: 2,
                            fillColor: t.seri === 0 ? '#257de0' : '#f47230',
                            fillOpacity: 1,
                        }}
                    >
                        <Tooltip>{t.keterangan}</Tooltip>
                    </CircleMarker>
                ))}
                <PasBatas titik={batas} />
            </MapContainer>

            <div className="absolute top-2 right-2 z-[1000]">
                <ToggleGroup
                    type="single"
                    size="sm"
                    value={lapisan}
                    onValueChange={(v) => v && setLapisan(v as LapisanPeta)}
                    className="rounded-md bg-background/90 shadow-sm backdrop-blur"
                >
                    <ToggleGroupItem value="satelit" className="px-2 text-xs">
                        Satelit
                    </ToggleGroupItem>
                    <ToggleGroupItem value="peta" className="px-2 text-xs">
                        Peta
                    </ToggleGroupItem>
                </ToggleGroup>
            </div>
        </div>
    );
}
