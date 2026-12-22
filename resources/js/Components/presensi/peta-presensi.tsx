import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import {
    Circle,
    CircleMarker,
    MapContainer,
    Polygon,
    TileLayer,
    Tooltip,
    useMap,
} from 'react-leaflet';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import type { Lokasi } from '@/hooks/use-lokasi';
import { TILE } from '@/lib/peta';
import type { LapisanPeta, TitikTengah } from '@/lib/peta';
import type { AreaSesi, Titik } from '@/types';

/** Sesuaikan tampilan peta setiap kali area atau posisi berubah. */
function PasBatas({ titik }: { titik: Titik[] }) {
    const map = useMap();
    const kunci = JSON.stringify(titik);

    useEffect(() => {
        const semua = JSON.parse(kunci) as Titik[];
        if (semua.length === 1) {
            map.setView(semua[0], 19);
        } else if (semua.length > 1) {
            map.fitBounds(L.latLngBounds(semua), {
                padding: [24, 24],
                maxZoom: 19,
            });
        }
    }, [map, kunci]);

    return null;
}

/**
 * Peta presensi: area sah (hijau bila posisi di dalamnya), titik posisi, dan lingkaran akurasi GPS.
 * Hanya tampilan; keputusan di server.
 */
export default function PetaPresensi({
    area,
    lokasi,
    areaDalamId,
    tengah,
}: {
    area: AreaSesi[];
    lokasi: Lokasi | null;
    areaDalamId?: number;
    tengah: TitikTengah;
}) {
    const [lapisan, setLapisan] = useState<LapisanPeta>('satelit');
    const titik: Titik[] = [
        ...area.flatMap((a) => a.poligon),
        ...(lokasi ? [[lokasi.lat, lokasi.lng] as Titik] : []),
    ];

    return (
        <div className="relative size-full">
            <MapContainer
                center={[tengah.lat, tengah.lng]}
                zoom={tengah.zoom}
                maxZoom={21}
                scrollWheelZoom={false}
                className="size-full"
            >
                <TileLayer
                    key={lapisan}
                    url={TILE[lapisan].url}
                    attribution={TILE[lapisan].attribution}
                    maxNativeZoom={19}
                    maxZoom={21}
                />
                {area.map((a) => {
                    const dalam = a.id === areaDalamId;
                    return (
                        <Polygon
                            key={a.id}
                            positions={a.poligon}
                            pathOptions={{
                                color: dalam ? '#059669' : '#2563eb',
                                weight: 2,
                                fillOpacity: dalam ? 0.25 : 0.12,
                            }}
                        >
                            <Tooltip sticky>{a.nama}</Tooltip>
                        </Polygon>
                    );
                })}
                {lokasi && (
                    <>
                        <Circle
                            center={[lokasi.lat, lokasi.lng]}
                            radius={lokasi.akurasi}
                            pathOptions={{
                                color: '#f59e0b',
                                weight: 1,
                                fillOpacity: 0.12,
                            }}
                        />
                        <CircleMarker
                            center={[lokasi.lat, lokasi.lng]}
                            radius={7}
                            pathOptions={{
                                color: '#ffffff',
                                weight: 2,
                                fillColor: '#dc2626',
                                fillOpacity: 1,
                            }}
                        >
                            <Tooltip>Posisi Anda</Tooltip>
                        </CircleMarker>
                    </>
                )}
                <PasBatas titik={titik} />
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
