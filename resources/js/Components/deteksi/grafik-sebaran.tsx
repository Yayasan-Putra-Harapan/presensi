import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

export type TitikSebaran = {
    id: number;
    x: number;
    y: number;
    /** 0 = seri pertama (normal), 1 = seri kedua (anomali). */
    seri: 0 | 1;
    judul: string;
    rincian: string;
};

const MARGIN = { atas: 12, kanan: 16, bawah: 40, kiri: 44 };
const RADIUS_TEMBAK = 24;
const WARNA = ['var(--seri-1)', 'var(--seri-2)'] as const;

/** Bentuk penanda: lingkaran (seri 1) dan belah ketupat (seri 2), supaya identitas tidak hanya warna. */
function Penanda({
    seri,
    x,
    y,
    r,
}: {
    seri: 0 | 1;
    x: number;
    y: number;
    r: number;
}) {
    const gaya = {
        fill: WARNA[seri],
        stroke: 'var(--card)',
        strokeWidth: 2,
    };

    if (seri === 0) {
        return <circle cx={x} cy={y} r={r} style={gaya} />;
    }

    const d = r * 1.35;

    return (
        <path
            d={`M${x},${y - d}L${x + d},${y}L${x},${y + d}L${x - d},${y}Z`}
            style={gaya}
        />
    );
}

function rentang(nilai: number[], bawaan: [number, number]): [number, number] {
    const min = Math.min(bawaan[0], ...nilai.map((n) => n - 0.25));
    const max = Math.max(bawaan[1], ...nilai.map((n) => n + 0.25));

    return [Math.floor(min), Math.ceil(max)];
}

function tick(a: number, b: number): number[] {
    const langkah = b - a > 8 ? 2 : 1;
    const hasil: number[] = [];
    for (let t = Math.ceil(a / langkah) * langkah; t <= b; t += langkah) {
        hasil.push(t);
    }

    return hasil;
}

/**
 * Grafik sebaran fitur f_lon × f_lat per pegawai-minggu. Titik fake GPS (variansi ≈ 0) berkumpul di
 * pojok kiri bawah (≈ −3), GPS normal di sekitar 1–2. Tiap titik punya area sentuh 24 px dan bisa
 * difokus keyboard (Enter membuka rincian, karena tiap titik adalah tautan); tooltip muncul saat hover maupun fokus. Nilai yang sama juga
 * ada di tabel di bawah grafik.
 */
export default function GrafikSebaran({
    titik,
    namaSeri,
    labelX,
    labelY,
    tautan,
    tinggi = 300,
    bawaanSumbu = [-3.5, 3],
}: {
    titik: TitikSebaran[];
    namaSeri: [string, string];
    labelX: string;
    labelY: string;
    /** Alamat rincian tiap titik; tanpa ini titik hanya bisa disorot. */
    tautan?: (id: number) => string;
    tinggi?: number;
    bawaanSumbu?: [number, number];
}) {
    const wadah = useRef<HTMLDivElement>(null);
    const [lebar, setLebar] = useState(600);
    const [sorot, setSorot] = useState<TitikSebaran | null>(null);

    useEffect(() => {
        const el = wadah.current;
        if (!el) return;
        const amati = new ResizeObserver(([e]) =>
            setLebar(Math.max(280, e.contentRect.width)),
        );
        amati.observe(el);

        return () => amati.disconnect();
    }, []);

    const [x0, x1] = useMemo(
        () =>
            rentang(
                titik.map((t) => t.x),
                bawaanSumbu,
            ),
        [titik, bawaanSumbu],
    );
    const [y0, y1] = useMemo(
        () =>
            rentang(
                titik.map((t) => t.y),
                bawaanSumbu,
            ),
        [titik, bawaanSumbu],
    );

    const lebarPlot = lebar - MARGIN.kiri - MARGIN.kanan;
    const tinggiPlot = tinggi - MARGIN.atas - MARGIN.bawah;
    const sx = (v: number) => MARGIN.kiri + ((v - x0) / (x1 - x0)) * lebarPlot;
    const sy = (v: number) =>
        MARGIN.atas + (1 - (v - y0) / (y1 - y0)) * tinggiPlot;

    const urut = [...titik].sort((a, b) => a.seri - b.seri);
    const jumlah = [0, 1].map((s) => titik.filter((t) => t.seri === s).length);

    return (
        <div className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                {namaSeri.map((nama, i) => (
                    <span
                        key={nama}
                        className="inline-flex items-center gap-1.5"
                    >
                        <svg width="14" height="14" aria-hidden>
                            <Penanda seri={i as 0 | 1} x={7} y={7} r={4} />
                        </svg>
                        {nama} ({jumlah[i]})
                    </span>
                ))}
            </div>
            <div ref={wadah} className="relative w-full">
                <svg
                    width={lebar}
                    height={tinggi}
                    aria-label={`Sebaran ${labelY} terhadap ${labelX}: ${jumlah[0]} ${namaSeri[0]}, ${jumlah[1]} ${namaSeri[1]}. Rincian ada di tabel.`}
                >
                    {tick(x0, x1).map((t) => (
                        <g key={`x${t}`}>
                            <line
                                x1={sx(t)}
                                x2={sx(t)}
                                y1={MARGIN.atas}
                                y2={MARGIN.atas + tinggiPlot}
                                stroke="var(--grid-grafik)"
                                strokeWidth={1}
                            />
                            <text
                                x={sx(t)}
                                y={MARGIN.atas + tinggiPlot + 16}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[11px] tabular-nums"
                            >
                                {t}
                            </text>
                        </g>
                    ))}
                    {tick(y0, y1).map((t) => (
                        <g key={`y${t}`}>
                            <line
                                x1={MARGIN.kiri}
                                x2={MARGIN.kiri + lebarPlot}
                                y1={sy(t)}
                                y2={sy(t)}
                                stroke="var(--grid-grafik)"
                                strokeWidth={1}
                            />
                            <text
                                x={MARGIN.kiri - 8}
                                y={sy(t) + 4}
                                textAnchor="end"
                                className="fill-muted-foreground text-[11px] tabular-nums"
                            >
                                {t}
                            </text>
                        </g>
                    ))}
                    <line
                        x1={MARGIN.kiri}
                        x2={MARGIN.kiri + lebarPlot}
                        y1={MARGIN.atas + tinggiPlot}
                        y2={MARGIN.atas + tinggiPlot}
                        stroke="var(--sumbu-grafik)"
                    />
                    <text
                        x={MARGIN.kiri + lebarPlot / 2}
                        y={tinggi - 4}
                        textAnchor="middle"
                        className="fill-muted-foreground text-[11px]"
                    >
                        {labelX}
                    </text>
                    <text
                        transform={`translate(12 ${MARGIN.atas + tinggiPlot / 2}) rotate(-90)`}
                        textAnchor="middle"
                        className="fill-muted-foreground text-[11px]"
                    >
                        {labelY}
                    </text>

                    {urut.map((t) => {
                        const penanda = (
                            <>
                                {/* Area sentuh 24 px, lebih besar dari penandanya. */}
                                <circle
                                    cx={sx(t.x)}
                                    cy={sy(t.y)}
                                    r={RADIUS_TEMBAK / 2}
                                    fill="transparent"
                                />
                                <Penanda
                                    seri={t.seri}
                                    x={sx(t.x)}
                                    y={sy(t.y)}
                                    r={sorot?.id === t.id ? 6.5 : 4.5}
                                />
                            </>
                        );
                        const sorotan = {
                            onMouseEnter: () => setSorot(t),
                            onMouseLeave: () => setSorot(null),
                            onFocus: () => setSorot(t),
                            onBlur: () => setSorot(null),
                        };

                        return tautan ? (
                            <a
                                key={t.id}
                                href={tautan(t.id)}
                                aria-label={`${t.judul}: ${labelX} ${t.x.toFixed(2)}, ${labelY} ${t.y.toFixed(2)}. ${t.rincian}`}
                                className="cursor-pointer outline-none"
                                onClick={(e) => {
                                    e.preventDefault();
                                    router.visit(tautan(t.id));
                                }}
                                {...sorotan}
                            >
                                {penanda}
                            </a>
                        ) : (
                            <g key={t.id} {...sorotan}>
                                {penanda}
                            </g>
                        );
                    })}
                </svg>

                {sorot && (
                    <div
                        className="pointer-events-none absolute z-10 min-w-40 rounded-md border bg-popover px-3 py-2 text-xs shadow-md"
                        style={{
                            left: Math.min(sx(sorot.x) + 12, lebar - 180),
                            top: Math.max(0, sy(sorot.y) - 60),
                        }}
                    >
                        <div className="flex items-center gap-1.5">
                            <span
                                className="inline-block h-0.5 w-3 rounded"
                                style={{ background: WARNA[sorot.seri] }}
                            />
                            <span className="font-semibold text-foreground tabular-nums">
                                {labelX} {sorot.x.toFixed(2)} · {labelY}{' '}
                                {sorot.y.toFixed(2)}
                            </span>
                        </div>
                        <div className="mt-0.5 text-muted-foreground">
                            {sorot.judul}
                        </div>
                        <div className="text-muted-foreground">
                            {sorot.rincian}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
