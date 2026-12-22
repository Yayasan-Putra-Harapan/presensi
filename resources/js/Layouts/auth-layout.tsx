import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { MerekAplikasi } from '@/Components/navigasi-aplikasi';
import TombolTema from '@/Components/tombol-tema';

/** Layout halaman tamu (login), mengikuti GuestLayout Master Data. */
export default function AuthLayout({ children }: { children: ReactNode }) {
    return (
        <div className="relative flex min-h-screen flex-col items-center justify-center bg-muted/40 p-4 sm:p-6 lg:p-8">
            <div className="absolute top-4 right-4 sm:top-8 sm:right-8">
                <TombolTema />
            </div>

            <div className="mb-6 flex flex-col items-center gap-2">
                <Link href="/">
                    <MerekAplikasi />
                </Link>
            </div>

            <div className="w-full sm:max-w-md">{children}</div>
        </div>
    );
}
