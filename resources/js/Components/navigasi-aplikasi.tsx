import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    Building2,
    CalendarClock,
    CalendarOff,
    ClipboardCheck,
    FilePenLine,
    Inbox,
    LayoutDashboard,
    MapPinCheckInside,
    Plane,
    Radar,
    ScrollText,
    ShieldAlert,
    ShieldCheck,
    Tags,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { useAkun } from '@/hooks/use-auth';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';

type ItemMenu = {
    title: string;
    href: string;
    icon: LucideIcon;
    tampil: boolean;
};
type GrupMenu = { label: string; items: ItemMenu[] };

/** Menu aktif bila URL sekarang sama dengan, atau berada di bawah, alamat menu. */
function aktif(pathname: string, href: string): boolean {
    return href === '/'
        ? pathname === '/'
        : pathname === href || pathname.startsWith(`${href}/`);
}

/**
 * Menu sesuai hak akses (`can` dari server), PLAN 7.1. Grup tanpa item tidak ditampilkan; cakupan
 * data (unit mana) tetap diperiksa server.
 */
function useGrupMenu(): GrupMenu[] {
    const { can } = useAkun();

    const grup: GrupMenu[] = [
        {
            label: 'Utama',
            items: [
                {
                    title: 'Dasbor',
                    href: rute.dasbor,
                    icon: LayoutDashboard,
                    tampil: true,
                },
            ],
        },
        {
            label: 'Presensi',
            items: [
                {
                    title: 'Presensi Saya',
                    href: rute.presensi,
                    icon: MapPinCheckInside,
                    tampil: can.presensi,
                },
                {
                    title: 'Izin & Cuti',
                    href: rute.izin,
                    icon: Plane,
                    tampil: can.presensi || can.koreksiLangsung,
                },
                {
                    title: 'Koreksi',
                    href: rute.koreksi,
                    icon: FilePenLine,
                    tampil: can.presensi,
                },
            ],
        },
        {
            label: 'Kepegawaian',
            items: [
                {
                    title: 'Pantau',
                    href: rute.pantau,
                    icon: Activity,
                    tampil: can.pantau,
                },
                {
                    title: 'Persetujuan',
                    href: rute.persetujuan,
                    icon: Inbox,
                    tampil: can.persetujuan,
                },
                {
                    title: 'Rekap',
                    href: rute.rekap,
                    icon: ClipboardCheck,
                    tampil: can.pantau,
                },
                {
                    title: 'Kuota Cuti',
                    href: rute.kuotaCuti,
                    icon: Wallet,
                    tampil: can.pantau,
                },
            ],
        },
        {
            label: 'Deteksi',
            items: [
                {
                    title: 'Anomali GPS',
                    href: rute.anomali,
                    icon: Radar,
                    tampil: can.deteksi,
                },
                {
                    title: 'Titip Absen',
                    href: rute.titipAbsen,
                    icon: ShieldAlert,
                    tampil: can.deteksi,
                },
                {
                    title: 'Riwayat Deteksi',
                    href: rute.riwayatDeteksi,
                    icon: ScrollText,
                    tampil: can.deteksi,
                },
            ],
        },
        {
            label: 'Pengaturan',
            items: [
                {
                    title: 'Jam Kerja',
                    href: rute.jamKerja,
                    icon: CalendarClock,
                    tampil: can.lihatJamKerja,
                },
                {
                    title: 'Hari Libur',
                    href: rute.hariLibur,
                    icon: CalendarOff,
                    tampil: can.lihatJamKerja,
                },
                {
                    title: 'Penyetuju',
                    href: rute.penyetuju,
                    icon: UserCheck,
                    tampil: can.lihatPenyetuju,
                },
                {
                    title: 'Jenis Cuti',
                    href: rute.jenisCuti,
                    icon: Tags,
                    tampil: can.lihatPenyetuju,
                },
                {
                    title: 'Gedung',
                    href: rute.gedung,
                    icon: Building2,
                    tampil: can.lihatGedung,
                },
                {
                    title: 'Pengguna',
                    href: rute.pengguna,
                    icon: Users,
                    tampil: can.lihatPengguna,
                },
            ],
        },
    ];

    return grup
        .map((g) => ({ ...g, items: g.items.filter((i) => i.tampil) }))
        .filter((g) => g.items.length > 0);
}

/** Logo + nama aplikasi di kepala sidebar & halaman login (gaya Master Data). */
export function MerekAplikasi() {
    return (
        <div className="flex items-center gap-3">
            <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
                <ShieldCheck className="h-5 w-5" />
            </div>
            <div className="text-left">
                <div className="text-sm font-semibold tracking-tight text-foreground">
                    Presensi Pegawai
                </div>
                <div className="text-xs text-muted-foreground">
                    Yayasan Putra Harapan
                </div>
            </div>
        </div>
    );
}

/** Daftar menu bergrup; dipakai sidebar desktop dan laci menu di layar kecil. */
export function NavigasiAplikasi({ onPilih }: { onPilih?: () => void }) {
    const pathname = usePage().url.split('?')[0];
    const grup = useGrupMenu();
    // Menu yang alamatnya paling panjang & cocok yang disorot.
    const hrefAktif = grup
        .flatMap((g) => g.items.map((i) => i.href))
        .filter((href) => aktif(pathname, href))
        .sort((a, b) => b.length - a.length)[0];

    return (
        <nav className="flex-1 space-y-4 overflow-y-auto p-4">
            {grup.map((g, i) => (
                <div key={g.label} className={cn('space-y-1', i > 0 && 'pt-1')}>
                    <div className="px-3 py-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        {g.label}
                    </div>
                    {g.items.map((item) => {
                        const Ikon = item.icon;
                        const sekarang = item.href === hrefAktif;

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                onClick={onPilih}
                                aria-current={sekarang ? 'page' : undefined}
                                className={cn(
                                    'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors',
                                    sekarang
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                <Ikon className="h-4 w-4 shrink-0" />
                                <span>{item.title}</span>
                            </Link>
                        );
                    })}
                </div>
            ))}
        </nav>
    );
}

/** Kartu peran di kaki sidebar: peran gabungan + unit & kategori. */
export function KartuPeran() {
    const user = useAkun();

    return (
        <div className="rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
            <div className="mb-1 flex flex-wrap items-center gap-1">
                {user.peran_label.map((p) => (
                    <Badge
                        key={p}
                        variant="secondary"
                        className="h-4 py-0 text-[9px]"
                    >
                        {p}
                    </Badge>
                ))}
            </div>
            <p>
                {user.sumber === 'master' ? 'Akun Master Data' : 'Akun lokal'}
                {user.unit && ` · ${user.unit.kode}`}
                {user.kategori_label && ` · ${user.kategori_label}`}
            </p>
        </div>
    );
}
