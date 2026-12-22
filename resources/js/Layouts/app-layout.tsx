import { Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronRight,
    KeyRound,
    LogOut,
    Menu,
    User as IkonPengguna,
    UserCog,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    KartuPeran,
    MerekAplikasi,
    NavigasiAplikasi,
} from '@/Components/navigasi-aplikasi';
import TombolTema from '@/Components/tombol-tema';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/Components/ui/sheet';
import { useAkun } from '@/hooks/use-auth';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import type { BreadcrumbItem } from '@/types';

const PERAN_SINGKAT: Record<string, string> = {
    admin: 'Admin',
    sdm: 'SDM',
    pimpinan: 'Pimpinan',
    penyetuju: 'Penyetuju',
    kepala_unit: 'Kepala Unit',
    pegawai: 'Pegawai',
};

/** Judul halaman di header; induk (selain Dasbor) tampil kecil di atasnya. */
function JudulHalaman({ breadcrumbs }: { breadcrumbs: BreadcrumbItem[] }) {
    const terakhir = breadcrumbs.at(-1);
    const induk = breadcrumbs.slice(1, -1);

    return (
        <div className="min-w-0">
            {induk.length > 0 && (
                <nav
                    aria-label="Breadcrumb"
                    className="flex items-center gap-1 text-xs text-muted-foreground"
                >
                    {induk.map((b) => (
                        <span key={b.title} className="flex items-center gap-1">
                            <Link
                                href={b.href}
                                className="hover:text-foreground"
                            >
                                {b.title}
                            </Link>
                            <ChevronRight className="h-3 w-3" />
                        </span>
                    ))}
                </nav>
            )}
            <h2 className="truncate text-base font-semibold text-neutral-900 dark:text-neutral-100">
                {terakhir?.title ?? 'Presensi Guru & Karyawan'}
            </h2>
        </div>
    );
}

function MenuPengguna() {
    const user = useAkun();
    const peran = PERAN_SINGKAT[user.peran[0] ?? ''] ?? 'Pengguna';
    const utama = user.can.kelolaPengguna;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm" className="gap-2">
                    <IkonPengguna className="h-4 w-4" />
                    <span className="hidden max-w-40 truncate sm:inline">
                        {user.name}
                    </span>
                    <Badge
                        variant={utama ? 'default' : 'secondary'}
                        className="ml-1 h-4 py-0 text-[10px]"
                    >
                        {peran}
                    </Badge>
                    <ChevronDown className="h-3 w-3 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuLabel className="font-normal">
                    <div className="flex flex-col space-y-1.5">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs text-muted-foreground">
                                Masuk sebagai
                            </p>
                            <Badge
                                variant={utama ? 'default' : 'secondary'}
                                className="h-4 py-0 text-[10px]"
                            >
                                {user.peran_label[0] ?? 'Pengguna'}
                            </Badge>
                        </div>
                        <p className="truncate text-xs leading-none font-semibold">
                            {user.email ?? user.nomor_induk ?? user.name}
                        </p>
                    </div>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        href={rute.profil}
                        className="flex w-full cursor-pointer items-center"
                    >
                        <IkonPengguna className="mr-2 h-4 w-4" />
                        <span>Profil Akun</span>
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        href={rute.kataSandi}
                        className="flex w-full cursor-pointer items-center"
                    >
                        <KeyRound className="mr-2 h-4 w-4" />
                        <span>Kata Sandi</span>
                    </Link>
                </DropdownMenuItem>
                {utama && (
                    <DropdownMenuItem asChild>
                        <Link
                            href={rute.pengguna}
                            className="flex w-full cursor-pointer items-center"
                        >
                            <UserCog className="mr-2 h-4 w-4" />
                            <span>Kelola Pengguna</span>
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    onClick={() =>
                        router.visit(endpoint.auth.logout().url, {
                            method: 'post',
                        })
                    }
                    className="cursor-pointer text-destructive focus:text-destructive"
                >
                    <LogOut className="mr-2 h-4 w-4" />
                    <span>Keluar</span>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * Layout utama setelah login, mengikuti AuthenticatedLayout Master Data: sidebar tetap di kiri,
 * header lengket berisi judul halaman, tombol tema, dan menu pengguna. Di layar kecil sidebar
 * dibuka lewat tombol menu. Dipasang otomatis per halaman (lib/layout.tsx).
 */
export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children?: ReactNode;
}) {
    const [laci, setLaci] = useState(false);

    return (
        <div className="flex min-h-screen bg-neutral-50/50 dark:bg-neutral-950">
            {/* Sidebar */}
            <aside className="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-neutral-200 bg-white shadow-sm md:flex dark:border-neutral-800 dark:bg-neutral-900">
                <div className="flex h-16 shrink-0 items-center border-b border-neutral-200 px-6 dark:border-neutral-800">
                    <Link href={rute.dasbor}>
                        <MerekAplikasi />
                    </Link>
                </div>
                <NavigasiAplikasi />
                <div className="border-t border-neutral-200 p-4 dark:border-neutral-800">
                    <KartuPeran />
                </div>
            </aside>

            {/* Laci menu (layar kecil) */}
            <Sheet open={laci} onOpenChange={setLaci}>
                <SheetContent
                    side="left"
                    className="flex w-64 flex-col gap-0 p-0 dark:bg-neutral-900"
                >
                    <SheetTitle className="sr-only">Menu</SheetTitle>
                    <SheetDescription className="sr-only">
                        Navigasi Presensi Pegawai
                    </SheetDescription>
                    <div className="flex h-16 shrink-0 items-center border-b border-neutral-200 px-6 dark:border-neutral-800">
                        <MerekAplikasi />
                    </div>
                    <NavigasiAplikasi onPilih={() => setLaci(false)} />
                    <div className="border-t border-neutral-200 p-4 dark:border-neutral-800">
                        <KartuPeran />
                    </div>
                </SheetContent>
            </Sheet>

            {/* Area utama */}
            <div className="flex min-w-0 flex-1 flex-col md:pl-64">
                <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-neutral-200 bg-white/80 px-4 backdrop-blur-md sm:px-6 dark:border-neutral-800 dark:bg-neutral-900/80">
                    <div className="flex min-w-0 items-center gap-2">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="md:hidden"
                            aria-label="Buka menu"
                            onClick={() => setLaci(true)}
                        >
                            <Menu className="h-5 w-5" />
                        </Button>
                        <JudulHalaman breadcrumbs={breadcrumbs} />
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                        <TombolTema />
                        <MenuPengguna />
                    </div>
                </header>

                <main className="flex min-w-0 flex-1 flex-col p-4 sm:p-6 lg:p-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
