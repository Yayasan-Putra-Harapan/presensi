import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Heading from '@/Components/heading';
import { Button } from '@/Components/ui/button';
import { Separator } from '@/Components/ui/separator';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

export default function SettingsLayout({ children }: { children?: ReactNode }) {
    const pathname = usePage().url.split('?')[0];
    const menu: NavItem[] = [
        { title: 'Profil', href: rute.profil },
        { title: 'Kata sandi', href: rute.kataSandi },
        { title: 'Tampilan', href: rute.tampilan },
    ];

    return (
        <div>
            <Heading
                title="Akun"
                description="Kelola profil, kata sandi, dan tampilan aplikasi"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Akun"
                    >
                        {menu.map((item) => (
                            <Button
                                key={item.href}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': pathname === item.href,
                                })}
                            >
                                <Link href={item.href}>{item.title}</Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
