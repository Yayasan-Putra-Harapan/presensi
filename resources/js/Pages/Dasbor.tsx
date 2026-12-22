import { Head, Link, usePoll } from '@inertiajs/react';
import {
    Activity,
    Building2,
    Clock,
    Inbox,
    MapPinCheckInside,
    RefreshCw,
    Users,
} from 'lucide-react';
import KartuKuota from '@/Components/kartu-kuota';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { useAkun } from '@/hooks/use-auth';
import { formatJam, formatWaktu } from '@/lib/format';
import { rute } from '@/lib/rute';
import type { HariIni, KuotaCuti } from '@/types';

type Dasbor = {
    presensi: HariIni | null;
    cuti: KuotaCuti[];
    unit: {
        tanggal: string;
        total: number;
        hadir: number;
        terlambat: number;
        dinas_luar: number;
        berhalangan: number;
        belum: number;
        alpa: number;
        unit: string;
        libur: { keterangan: string; unit: string }[];
    } | null;
    menunggu: number | null;
    admin: {
        pegawai: number;
        gedung: number;
        gedung_tanpa_area: number;
        sinkron_terakhir: {
            status: string;
            status_label: string;
            waktu: string;
        } | null;
    } | null;
};

const jam = (j: string | null) => (j ? j.replace(':', '.') : '');

function KartuPresensiHariIni({ h }: { h: HariIni }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <MapPinCheckInside className="size-4" /> Presensi hari ini
                </CardTitle>
                <CardDescription>
                    {h.label}
                    {h.unit && ` · ${h.unit.kode}`}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-2">
                {h.kartu.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {h.libur
                            ? `Libur: ${h.libur}.`
                            : (h.catatan ?? 'Tidak ada jam kerja hari ini.')}
                    </p>
                ) : (
                    h.kartu.map((k) => (
                        <div
                            key={k.id}
                            className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm"
                        >
                            <div>
                                <div className="font-medium">
                                    {k.jenis_label}
                                </div>
                                <div className="text-xs text-muted-foreground tabular-nums">
                                    {jam(k.jam_mulai)}–{jam(k.jam_selesai)}
                                </div>
                            </div>
                            {k.presensi ? (
                                <BadgeKehadiran
                                    status={k.status}
                                    label={`${k.status_label} ${formatJam(k.presensi.waktu)}${k.menit_terlambat ? ` +${k.menit_terlambat}′` : ''}`}
                                />
                            ) : k.status !== 'belum' ? (
                                <BadgeKehadiran
                                    status={k.status}
                                    label={k.status_label}
                                />
                            ) : (
                                <StatusBadge
                                    status={k.keadaan}
                                    label={k.keadaan_label}
                                />
                            )}
                        </div>
                    ))
                )}
            </CardContent>
            {h.kartu.some((k) => k.bisa_presensi) && (
                <CardFooter>
                    <Button asChild className="w-full">
                        <Link href={rute.presensi}>
                            <MapPinCheckInside /> Presensi sekarang
                        </Link>
                    </Button>
                </CardFooter>
            )}
        </Card>
    );
}

function Angka({
    label,
    nilai,
    kelas,
}: {
    label: string;
    nilai: number;
    kelas?: string;
}) {
    return (
        <div>
            <div
                className={`text-2xl font-semibold tabular-nums ${kelas ?? ''}`}
            >
                {nilai}
            </div>
            <div className="text-xs text-muted-foreground">{label}</div>
        </div>
    );
}

export default function HalamanDasbor({ dasbor }: { dasbor: Dasbor }) {
    const user = useAkun();
    const u = dasbor.unit;

    usePoll(60_000, { only: ['dasbor'] });

    return (
        <div className="flex flex-col gap-6">
            <Head title="Dasbor" />
            <div>
                <h1 className="text-lg font-semibold">
                    Selamat datang, {user.name}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {user.peran_label.join(' · ')}
                    {user.unit && ` · ${user.unit.nama}`}
                </p>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                {dasbor.presensi && (
                    <KartuPresensiHariIni h={dasbor.presensi} />
                )}

                {u && (
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Activity className="size-4" /> Kehadiran hari
                                ini
                            </CardTitle>
                            <CardDescription>
                                {u.unit} · berdasarkan sesi datang
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="grid grid-cols-3 gap-4 sm:grid-cols-6">
                                <Angka
                                    label={`hadir dari ${u.total}`}
                                    nilai={u.hadir}
                                    kelas="text-emerald-600 dark:text-emerald-400"
                                />
                                <Angka
                                    label="terlambat"
                                    nilai={u.terlambat}
                                    kelas="text-amber-600 dark:text-amber-400"
                                />
                                <Angka
                                    label="dinas luar"
                                    nilai={u.dinas_luar}
                                />
                                <Angka
                                    label="izin/sakit/cuti"
                                    nilai={u.berhalangan}
                                    kelas="text-sky-600 dark:text-sky-400"
                                />
                                <Angka label="belum" nilai={u.belum} />
                                <Angka
                                    label="alpa"
                                    nilai={u.alpa}
                                    kelas="text-red-600 dark:text-red-400"
                                />
                            </div>
                            {u.libur.length > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    Libur:{' '}
                                    {u.libur
                                        .map(
                                            (l) =>
                                                `${l.keterangan} (${l.unit})`,
                                        )
                                        .join(', ')}
                                </p>
                            )}
                        </CardContent>
                        <CardFooter className="gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={rute.pantau}>Buka Pantau</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={rute.rekap}>Rekap</Link>
                            </Button>
                        </CardFooter>
                    </Card>
                )}

                {dasbor.menunggu !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Inbox className="size-4" /> Persetujuan
                            </CardTitle>
                            <CardDescription>
                                Izin, cuti, dinas luar, dan koreksi yang
                                menunggu Anda
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-semibold tabular-nums">
                                {dasbor.menunggu}
                            </div>
                        </CardContent>
                        <CardFooter>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={rute.persetujuan}>
                                    Buka kotak persetujuan
                                </Link>
                            </Button>
                        </CardFooter>
                    </Card>
                )}

                {dasbor.admin && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <RefreshCw className="size-4" /> Data Master
                            </CardTitle>
                            <CardDescription>
                                Cermin dari Master Data
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            <p className="flex items-center gap-2">
                                <Users className="size-4 text-muted-foreground" />{' '}
                                {dasbor.admin.pegawai} pegawai aktif
                            </p>
                            <p className="flex items-center gap-2">
                                <Building2 className="size-4 text-muted-foreground" />{' '}
                                {dasbor.admin.gedung} gedung ·{' '}
                                {dasbor.admin.gedung_tanpa_area} tanpa area
                            </p>
                            <p className="flex items-center gap-2">
                                <Clock className="size-4 text-muted-foreground" />
                                {dasbor.admin.sinkron_terakhir ? (
                                    <>
                                        Sinkron terakhir{' '}
                                        {formatWaktu(
                                            dasbor.admin.sinkron_terakhir.waktu,
                                        )}{' '}
                                        <StatusBadge
                                            status={
                                                dasbor.admin.sinkron_terakhir
                                                    .status
                                            }
                                            label={
                                                dasbor.admin.sinkron_terakhir
                                                    .status_label
                                            }
                                        />
                                    </>
                                ) : (
                                    'Belum pernah sinkron'
                                )}
                            </p>
                        </CardContent>
                        {user.can.lihatPengguna && (
                            <CardFooter>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={rute.pengguna}>
                                        Pengguna & sinkronisasi
                                    </Link>
                                </Button>
                            </CardFooter>
                        )}
                    </Card>
                )}
            </div>

            {dasbor.cuti.length > 0 && (
                <section className="space-y-2">
                    <h2 className="text-sm font-semibold">Sisa cuti</h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {dasbor.cuti.map((k) => (
                            <KartuKuota key={k.jenis_cuti_id} kuota={k} />
                        ))}
                    </div>
                </section>
            )}

            {!dasbor.presensi && !u && !dasbor.admin && (
                <Alert>
                    <AlertDescription>
                        Akun Anda tidak wajib presensi dan tidak punya menu
                        petugas.
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
