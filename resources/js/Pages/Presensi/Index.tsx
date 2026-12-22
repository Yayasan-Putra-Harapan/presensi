import { Head, Link, router, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    FilePenLine,
    Info,
    LocateFixed,
    MapPin,
    MapPinCheckInside,
    Plane,
    RefreshCw,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import PetaPresensi from '@/Components/presensi/peta-presensi';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Spinner } from '@/Components/ui/spinner';
import { useForm } from '@/hooks/use-form';
import { useLokasi } from '@/hooks/use-lokasi';
import { endpoint } from '@/lib/endpoint';
import { formatJam } from '@/lib/format';
import { formatJarak, jarakKePoligon, titikDalamPoligon } from '@/lib/geo';
import type { TitikTengah } from '@/lib/peta';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type {
    HariIni,
    KartuSesi,
    RiwayatPresensi,
    SelKehadiran,
} from '@/types';

type Props = {
    hariIni: HariIni;
    riwayat: RiwayatPresensi;
    peta: TitikTengah;
    akurasiMaks: number | null;
};

/** "06:30" → "06.30" */
const jam = (j: string | null) => (j ? j.replace(':', '.') : '');

/* ------------------------------------------------------------------ kartu Datang / Pulang */

function Kotak({
    nada,
    ikon,
    children,
}: {
    nada: 'sukses' | 'info' | 'peringatan' | 'bahaya' | 'netral';
    ikon: ReactNode;
    children: ReactNode;
}) {
    const kelas = {
        sukses: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100',
        info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/50 dark:text-sky-100',
        peringatan:
            'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
        bahaya: 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950/50 dark:text-red-100',
        netral: 'border-border bg-muted/50 text-muted-foreground',
    }[nada];

    return (
        <div
            className={cn(
                'flex items-start gap-2 rounded-md border px-3 py-2 text-sm [&_svg]:mt-0.5 [&_svg]:size-4 [&_svg]:shrink-0',
                kelas,
            )}
        >
            {ikon}
            <div className="min-w-0">{children}</div>
        </div>
    );
}

function Keterangan({ s }: { s: KartuSesi }) {
    if (s.presensi) {
        return (
            <Kotak
                nada={s.status === 'terlambat' ? 'peringatan' : 'sukses'}
                ikon={<CheckCircle2 />}
            >
                Tercatat pukul {formatJam(s.presensi.waktu)} ·{' '}
                {s.presensi.status_label}
                {s.menit_terlambat > 0 && ` ${s.menit_terlambat} menit`}
                {s.berizin && ' (berizin)'}
                {s.presensi.gedung && ` · ${s.presensi.gedung}`}
            </Kotak>
        );
    }
    if (s.manual) {
        return (
            <Kotak nada="info" ikon={<Info />}>
                {s.status_label} (koreksi manual).
            </Kotak>
        );
    }
    if (s.izin && !s.menunggu_izin) {
        return (
            <Kotak nada="info" ikon={<Info />}>
                {s.izin.jenis_label} disetujui ({s.izin.rentang}), jadi Anda
                tidak wajib presensi {s.jenis_label.toLowerCase()} ini.
                {s.bisa_presensi &&
                    ' Bila ternyata hadir, tetap boleh presensi.'}
            </Kotak>
        );
    }
    if (s.status === 'alpa') {
        return (
            <Kotak nada="bahaya" ikon={<XCircle />}>
                Tidak ada presensi.{' '}
                {s.menunggu_izin && s.izin
                    ? `${s.izin.jenis_label} masih menunggu persetujuan; status berubah otomatis bila disetujui.`
                    : 'Bila lupa atau GPS gagal padahal hadir, ajukan koreksi.'}
            </Kotak>
        );
    }
    if (s.menunggu_izin && s.izin) {
        return (
            <Kotak nada="peringatan" ikon={<Clock />}>
                {s.izin.jenis_label} menunggu persetujuan. Sampai disetujui,
                sesi ini tetap wajib.
            </Kotak>
        );
    }
    if (s.tanpa_area) {
        return (
            <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                Area gedung untuk sesi ini belum digambar di Master Data.
                Hubungi admin.
            </Kotak>
        );
    }
    if (s.keadaan === 'belum_dibuka') {
        return (
            <Kotak nada="netral" ikon={<Clock />}>
                Presensi {s.jenis_label.toLowerCase()} dibuka pukul{' '}
                {jam(s.jam_mulai)}.
            </Kotak>
        );
    }

    return (
        <Kotak nada="netral" ikon={<MapPin />}>
            Tekan Presensi setelah Anda berada di {s.lokasi.join(' / ')}.
            Ditutup pukul {jam(s.jam_selesai)}.
        </Kotak>
    );
}

function KartuPresensi({
    s,
    tanggal,
    onPresensi,
}: {
    s: KartuSesi;
    tanggal: string;
    onPresensi: () => void;
}) {
    const badge =
        s.status !== 'belum' ? (
            <BadgeKehadiran status={s.status} label={s.status_label} />
        ) : (
            <StatusBadge status={s.keadaan} label={s.keadaan_label} />
        );
    const menunggu = s.keadaan === 'belum_dibuka' && !s.presensi;
    const bisaIzin = !s.presensi && !s.izin && s.keadaan !== 'ditutup';
    const bisaKoreksi = s.status === 'alpa' && !s.menunggu_izin;

    return (
        <Card
            className={cn(
                s.bisa_presensi &&
                    'border-emerald-300 ring-1 ring-emerald-200 dark:border-emerald-800 dark:ring-emerald-950',
            )}
        >
            <CardHeader className="flex flex-row items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <CardTitle className="text-base">{s.jenis_label}</CardTitle>
                    <CardDescription className="tabular-nums">
                        {s.nama} · {jam(s.jam_mulai)}–{jam(s.jam_selesai)}
                        {s.batas_tepat_waktu &&
                            ` · tepat waktu s.d. ${jam(s.batas_tepat_waktu)}`}
                    </CardDescription>
                </div>
                {badge}
            </CardHeader>
            <CardContent className="space-y-3">
                {s.lokasi.length > 0 && (
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <MapPin className="size-3.5 shrink-0" />
                        {s.lokasi.join(', ')}
                    </p>
                )}
                <Keterangan s={s} />
            </CardContent>
            {(s.bisa_presensi || menunggu || bisaIzin || bisaKoreksi) && (
                <CardFooter className="flex flex-wrap gap-2">
                    {s.bisa_presensi && (
                        <Button
                            onClick={onPresensi}
                            className="flex-1 sm:flex-none"
                        >
                            <MapPinCheckInside /> Presensi{' '}
                            {s.jenis_label.toLowerCase()}
                        </Button>
                    )}
                    {menunggu && (
                        <Button variant="outline" disabled>
                            <Clock /> Dibuka {jam(s.jam_mulai)}
                        </Button>
                    )}
                    {bisaIzin && (
                        <Button variant="ghost" asChild>
                            <Link
                                href={`${rute.izin}?ajukan=1&tanggal=${tanggal}`}
                            >
                                <Plane /> Tidak bisa hadir?
                            </Link>
                        </Button>
                    )}
                    {bisaKoreksi && (
                        <Button variant="ghost" asChild>
                            <Link
                                href={`${rute.koreksi}?sesi=${s.id}&tanggal=${tanggal}`}
                            >
                                <FilePenLine /> Ajukan koreksi
                            </Link>
                        </Button>
                    )}
                </CardFooter>
            )}
        </Card>
    );
}

/* ------------------------------------------------------------------ dialog presensi GPS */

function warnaAkurasi(akurasi: number) {
    if (akurasi <= 20) return 'text-emerald-600 dark:text-emerald-400';
    if (akurasi <= 50) return 'text-amber-600 dark:text-amber-400';
    return 'text-red-600 dark:text-red-400';
}

function DialogPresensi({
    sesi,
    peta,
    akurasiMaks,
    onClose,
}: {
    sesi: KartuSesi;
    peta: TitikTengah;
    akurasiMaks: number | null;
    onClose: () => void;
}) {
    const { keadaan, ambil } = useLokasi();
    const form = useForm({ sesi_presensi_id: sesi.id });

    useEffect(() => {
        ambil();
    }, [ambil]);

    const lokasi = keadaan.jenis === 'siap' ? keadaan.lokasi : null;
    const areaDalam = lokasi
        ? sesi.area.find((a) =>
              titikDalamPoligon(lokasi.lat, lokasi.lng, a.poligon),
          )
        : undefined;
    const jarak =
        lokasi && !areaDalam
            ? Math.min(
                  ...sesi.area.map((a) =>
                      jarakKePoligon(lokasi.lat, lokasi.lng, a.poligon),
                  ),
              )
            : null;
    const akurasiTerlaluBesar =
        lokasi !== null && akurasiMaks !== null && lokasi.akurasi > akurasiMaks;

    const kirim = () => {
        if (!lokasi) return;
        form.transform(() => ({
            sesi_presensi_id: sesi.id,
            latitude: lokasi.lat,
            longitude: lokasi.lng,
            akurasi: lokasi.akurasi,
            waktu_perangkat: new Date(lokasi.waktu).toISOString(),
        }));
        form.submit(endpoint.presensi.store(), { onSuccess: onClose });
    };

    return (
        <DialogContent className="max-h-[95vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Presensi {sesi.nama}</DialogTitle>
                <DialogDescription>
                    Pastikan Anda sudah berada di {sesi.lokasi.join(' / ')}.
                    Waktu presensi dicatat dari jam server.
                </DialogDescription>
            </DialogHeader>

            <div className="h-72 overflow-hidden rounded-md border sm:h-80">
                <PetaPresensi
                    area={sesi.area}
                    lokasi={lokasi}
                    areaDalamId={areaDalam?.id}
                    tengah={peta}
                />
            </div>

            {keadaan.jenis === 'mencari' && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mengambil lokasi GPS… Tetap di tempat terbuka.
                </p>
            )}

            {keadaan.jenis === 'galat' && (
                <Alert variant="destructive">
                    <AlertTriangle />
                    <AlertTitle>{keadaan.pesan}</AlertTitle>
                    {keadaan.panduan && (
                        <AlertDescription>{keadaan.panduan}</AlertDescription>
                    )}
                </Alert>
            )}

            {lokasi && (
                <div className="space-y-2 text-sm">
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span className="flex items-center gap-1.5">
                            <LocateFixed className="size-4 text-muted-foreground" />
                            Akurasi{' '}
                            <span
                                className={cn(
                                    'font-medium tabular-nums',
                                    warnaAkurasi(lokasi.akurasi),
                                )}
                            >
                                ±{Math.round(lokasi.akurasi)} m
                            </span>
                        </span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {lokasi.lat.toFixed(6)}, {lokasi.lng.toFixed(6)}
                        </span>
                    </p>
                    {areaDalam ? (
                        <Kotak nada="sukses" ikon={<CheckCircle2 />}>
                            Posisi terdeteksi di dalam area {areaDalam.nama}.
                        </Kotak>
                    ) : (
                        <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                            Posisi terdeteksi di luar area
                            {jarak !== null && Number.isFinite(jarak)
                                ? ` (sekitar ${formatJarak(jarak)} dari batas)`
                                : ''}
                            . Dekati lokasi lalu ambil ulang. Anda tetap bisa
                            mengirim; server yang memutuskan.
                        </Kotak>
                    )}
                    {akurasiTerlaluBesar && (
                        <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                            Akurasi melebihi batas ±{akurasiMaks} m, kemungkinan
                            ditolak. Pindah ke area terbuka lalu ambil ulang.
                        </Kotak>
                    )}
                </div>
            )}

            <DialogFooter className="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={ambil}
                    disabled={keadaan.jenis === 'mencari' || form.processing}
                >
                    <RefreshCw /> Ambil ulang lokasi
                </Button>
                <Button
                    type="button"
                    onClick={kirim}
                    disabled={!lokasi || form.processing}
                >
                    {form.processing ? <Spinner /> : <MapPinCheckInside />}{' '}
                    Kirim presensi
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}

/* ------------------------------------------------------------------ riwayat bulanan */

function Sel({ sel, tanggal }: { sel: SelKehadiran | null; tanggal: string }) {
    if (!sel) {
        return <span className="text-xs text-muted-foreground">-</span>;
    }

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <BadgeKehadiran
                status={sel.status}
                label={
                    sel.jam
                        ? `${sel.status_label} ${sel.jam}`
                        : sel.status_label
                }
            />
            {sel.menit_terlambat > 0 && (
                <span className="text-xs text-amber-700 dark:text-amber-400">
                    +{sel.menit_terlambat} mnt
                </span>
            )}
            {sel.manual && (
                <span className="text-xs text-muted-foreground">manual</span>
            )}
            {sel.izin && sel.status !== 'alpa' && sel.sumber === 'izin' && (
                <span className="text-xs text-muted-foreground">
                    {sel.izin}
                </span>
            )}
            {(sel.menunggu_izin || sel.menunggu_koreksi) && (
                <span className="text-xs text-amber-700 dark:text-amber-400">
                    menunggu
                </span>
            )}
            {sel.bisa_ajukan_koreksi && (
                <Link
                    href={`${rute.koreksi}?sesi=${sel.sesi_id}&tanggal=${tanggal}`}
                    className="text-xs font-medium text-primary underline-offset-2 hover:underline"
                >
                    Ajukan koreksi
                </Link>
            )}
        </div>
    );
}

function Riwayat({ riwayat }: { riwayat: RiwayatPresensi }) {
    const r = riwayat.ringkasan;
    const ke = (bulan: string | null) =>
        bulan &&
        router.get(
            rute.presensi,
            { bulan },
            { only: ['riwayat'], preserveState: true, preserveScroll: true },
        );

    return (
        <section className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
            <PageHeader
                title={`Riwayat ${riwayat.label}`}
                description={`Hari wajib ${r.hari_wajib} · hadir ${r.hadir} · terlambat ${r.terlambat} (${r.menit_terlambat} menit) · izin/sakit/cuti ${r.izin + r.sakit + r.cuti} · alpa ${r.alpa} · pulang tidak tercatat ${r.pulang_tidak_tercatat}${r.persen !== null ? ` · ${String(r.persen).replace('.', ',')}% hadir` : ''}`}
                actions={
                    <div className="flex gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Bulan sebelumnya"
                            disabled={!riwayat.sebelumnya}
                            onClick={() => ke(riwayat.sebelumnya)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Bulan berikutnya"
                            disabled={!riwayat.berikutnya}
                            onClick={() => ke(riwayat.berikutnya)}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                }
            />
            {riwayat.hari.length === 0 ? (
                <Kosong>Belum ada hari wajib presensi di bulan ini.</Kosong>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left text-xs text-muted-foreground">
                                <th className="py-2 pr-4 font-medium">
                                    Tanggal
                                </th>
                                <th className="py-2 pr-4 font-medium">
                                    Datang
                                </th>
                                <th className="py-2 font-medium">Pulang</th>
                            </tr>
                        </thead>
                        <tbody>
                            {riwayat.hari.map((h) => (
                                <tr
                                    key={h.tanggal}
                                    className="border-b last:border-0"
                                >
                                    <td className="py-2 pr-4 whitespace-nowrap">
                                        {h.label}
                                    </td>
                                    <td className="py-2 pr-4">
                                        <Sel
                                            sel={h.datang}
                                            tanggal={h.tanggal}
                                        />
                                    </td>
                                    <td className="py-2">
                                        <Sel
                                            sel={h.pulang}
                                            tanggal={h.tanggal}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

/* ------------------------------------------------------------------ halaman */

export default function HalamanPresensi({
    hariIni,
    riwayat,
    peta,
    akurasiMaks,
}: Props) {
    const [presensi, setPresensi] = useState<KartuSesi | null>(null);

    // Perbarui kartu tiap menit supaya sesi terbuka/tertutup tanpa muat ulang halaman.
    usePoll(60_000, { only: ['hariIni'] });

    const amanUntukGps =
        typeof window === 'undefined' || window.isSecureContext;

    return (
        <div className="flex flex-col gap-6">
            <Head title="Presensi Saya" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Presensi Hari Ini"
                    description={
                        <span className="flex items-center gap-1.5">
                            <Clock className="size-3.5" /> {hariIni.label}
                            {hariIni.unit && ` · ${hariIni.unit.nama}`}
                        </span>
                    }
                />

                {!amanUntukGps && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Presensi harus lewat https://</AlertTitle>
                        <AlertDescription>
                            Browser tidak memberi lokasi GPS pada alamat http.
                            Buka aplikasi lewat alamat https.
                        </AlertDescription>
                    </Alert>
                )}

                {hariIni.kartu.length === 0 ? (
                    <Kosong>
                        {hariIni.libur
                            ? `Hari ini libur: ${hariIni.libur}.`
                            : (hariIni.catatan ??
                              'Tidak ada jam kerja untuk Anda hari ini.')}
                    </Kosong>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {hariIni.kartu.map((s) => (
                            <KartuPresensi
                                key={s.id}
                                s={s}
                                tanggal={hariIni.tanggal}
                                onPresensi={() => setPresensi(s)}
                            />
                        ))}
                    </div>
                )}
            </div>

            <Riwayat riwayat={riwayat} />

            <Dialog
                open={presensi !== null}
                onOpenChange={(buka) => !buka && setPresensi(null)}
            >
                {presensi && (
                    <DialogPresensi
                        key={presensi.id}
                        sesi={presensi}
                        peta={peta}
                        akurasiMaks={akurasiMaks}
                        onClose={() => setPresensi(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
