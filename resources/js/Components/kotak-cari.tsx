import { Search } from 'lucide-react';
import { useState } from 'react';
import { Input } from '@/Components/ui/input';
import { cn } from '@/lib/utils';

/** Kotak pencarian yang mengirim kata kunci saat Enter ditekan. */
export default function KotakCari({
    nilai,
    onCari,
    placeholder = 'Cari…',
    className,
}: {
    nilai: string;
    onCari: (kata: string) => void;
    placeholder?: string;
    className?: string;
}) {
    const [teks, setTeks] = useState(nilai);

    return (
        <form
            className={cn('relative w-full sm:w-64', className)}
            onSubmit={(e) => {
                e.preventDefault();
                onCari(teks.trim());
            }}
        >
            <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
            <Input
                type="search"
                value={teks}
                onChange={(e) => setTeks(e.target.value)}
                placeholder={placeholder}
                className="pl-8"
            />
        </form>
    );
}
