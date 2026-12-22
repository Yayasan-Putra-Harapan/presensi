import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import type { MetaHalaman } from '@/types';

/** Nomor halaman yang ditampilkan: pertama, terakhir, dan dua di sekitar halaman aktif. */
function daftarHalaman(sekarang: number, terakhir: number): (number | '…')[] {
    const hasil: (number | '…')[] = [];

    for (let n = 1; n <= terakhir; n++) {
        if (n === 1 || n === terakhir || Math.abs(n - sekarang) <= 2) {
            hasil.push(n);
        } else if (hasil.at(-1) !== '…') {
            hasil.push('…');
        }
    }

    return hasil;
}

/** Navigasi halaman dari `meta` paginasi Laravel. */
export default function PaginationBar({
    meta,
    onHalaman,
}: {
    meta: MetaHalaman;
    onHalaman: (halaman: number) => void;
}) {
    const { current_page, last_page, from, to, total } = meta;

    if (last_page <= 1) {
        return <p className="text-sm text-muted-foreground">{total} data</p>;
    }

    return (
        <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
            <p className="text-sm text-muted-foreground">
                Menampilkan {from}–{to} dari {total} data
            </p>
            <nav className="flex flex-wrap items-center gap-1">
                <Button
                    size="icon"
                    variant="outline"
                    className="size-8"
                    aria-label="Halaman sebelumnya"
                    disabled={current_page <= 1}
                    onClick={() => onHalaman(current_page - 1)}
                >
                    <ChevronLeft />
                </Button>
                {daftarHalaman(current_page, last_page).map((n, i) =>
                    n === '…' ? (
                        <span key={`elipsis-${i}`} className="px-1 text-sm">
                            …
                        </span>
                    ) : (
                        <Button
                            key={n}
                            size="sm"
                            variant="outline"
                            className={cn(
                                'h-8 min-w-8 px-2',
                                n === current_page &&
                                    'border-primary bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground',
                            )}
                            onClick={() => onHalaman(n)}
                        >
                            {n}
                        </Button>
                    ),
                )}
                <Button
                    size="icon"
                    variant="outline"
                    className="size-8"
                    aria-label="Halaman berikutnya"
                    disabled={current_page >= last_page}
                    onClick={() => onHalaman(current_page + 1)}
                >
                    <ChevronRight />
                </Button>
            </nav>
        </div>
    );
}
