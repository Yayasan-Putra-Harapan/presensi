import { Check, ChevronsUpDown, Search } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { cn } from '@/lib/utils';
import type { Opsi } from '@/types';

const MAKS_TAMPIL = 50;

/**
 * Pilihan dengan kotak pencarian untuk daftar panjang (mis. ratusan pegawai).
 * Panel dirender inline (bukan portal) supaya aman dipakai di dalam Dialog.
 */
export default function CariOpsi({
    id,
    opsi,
    value,
    onChange,
    placeholder = 'Pilih…',
    disabled,
}: {
    id?: string;
    opsi: Opsi[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
}) {
    const [buka, setBuka] = useState(false);
    const [cari, setCari] = useState('');

    const terpilih = opsi.find((o) => o.value === value);
    const kata = cari.trim().toLowerCase();
    const cocok = kata
        ? opsi.filter((o) => o.label.toLowerCase().includes(kata))
        : opsi;

    return (
        <div className="grid gap-1">
            <Button
                id={id}
                type="button"
                variant="outline"
                disabled={disabled}
                onClick={() => setBuka((b) => !b)}
                className={cn(
                    'w-full justify-between font-normal',
                    !terpilih && 'text-muted-foreground',
                )}
            >
                <span className="truncate">
                    {terpilih?.label ?? placeholder}
                </span>
                <ChevronsUpDown className="opacity-50" />
            </Button>

            {buka && (
                <div className="rounded-md border bg-popover p-2 shadow-sm">
                    <div className="relative">
                        <Search className="absolute top-2.5 left-2 size-4 text-muted-foreground" />
                        <Input
                            // Panel dibuka oleh klik pengguna, jadi kotak cari langsung difokuskan.
                            ref={(el) => el?.focus()}
                            value={cari}
                            onChange={(e) => setCari(e.target.value)}
                            placeholder="Ketik nama atau nomor induk…"
                            className="pl-8"
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (cocok.length > 0) {
                                        onChange(cocok[0].value);
                                        setBuka(false);
                                    }
                                }
                            }}
                        />
                    </div>
                    <ul className="mt-2 max-h-56 overflow-y-auto text-sm">
                        {cocok.slice(0, MAKS_TAMPIL).map((o) => (
                            <li key={o.value}>
                                <button
                                    type="button"
                                    className="flex w-full items-center gap-2 rounded px-2 py-1.5 text-left hover:bg-accent"
                                    onClick={() => {
                                        onChange(o.value);
                                        setBuka(false);
                                        setCari('');
                                    }}
                                >
                                    <Check
                                        className={cn(
                                            'size-4 shrink-0',
                                            o.value === value
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                    <span className="truncate">{o.label}</span>
                                </button>
                            </li>
                        ))}
                        {cocok.length === 0 && (
                            <li className="px-2 py-1.5 text-muted-foreground">
                                Tidak ditemukan.
                            </li>
                        )}
                        {cocok.length > MAKS_TAMPIL && (
                            <li className="px-2 py-1.5 text-xs text-muted-foreground">
                                {cocok.length - MAKS_TAMPIL} lainnya, persempit
                                pencarian.
                            </li>
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
}
