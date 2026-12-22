import { Head, Link } from '@inertiajs/react';
import { SearchX, ServerCrash, ShieldX, TimerOff } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useAkunAtauNull } from '@/hooks/use-auth';
import { rute } from '@/lib/rute';

const TAMPILAN: Record<
    number,
    { judul: string; pesan: string; ikon: LucideIcon }
> = {
    403: {
        judul: 'Akses ditolak',
        pesan: 'Anda tidak memiliki akses ke halaman ini.',
        ikon: ShieldX,
    },
    404: {
        judul: 'Halaman tidak ditemukan',
        pesan: 'Alamat yang Anda buka tidak ada atau datanya sudah dihapus.',
        ikon: SearchX,
    },
    503: {
        judul: 'Layanan sedang tidak tersedia',
        pesan: 'Coba lagi beberapa saat lagi.',
        ikon: TimerOff,
    },
};

/** Halaman galat Inertia (403, 404, 500, 503) dari bootstrap/app.php. */
export default function Galat({
    status,
    pesan,
}: {
    status: number;
    pesan: string | null;
}) {
    const user = useAkunAtauNull();
    const tampilan = TAMPILAN[status] ?? {
        judul: 'Terjadi kesalahan',
        pesan: 'Server mengalami kendala. Coba lagi beberapa saat lagi.',
        ikon: ServerCrash,
    };
    const Ikon = tampilan.ikon;

    return (
        <div className="flex min-h-[60vh] flex-1 flex-col items-center justify-center gap-3 p-10 text-center">
            <Head title={tampilan.judul} />
            <Ikon className="size-10 text-muted-foreground" />
            <h1 className="text-lg font-semibold">{tampilan.judul}</h1>
            <p className="max-w-md text-sm text-muted-foreground">
                {pesan ?? tampilan.pesan}
            </p>
            <Button asChild variant="outline">
                <Link href={user ? rute.dasbor : rute.login}>
                    {user ? 'Kembali ke dasbor' : 'Ke halaman masuk'}
                </Link>
            </Button>
        </div>
    );
}
