import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { cn } from '@/lib/utils';
import type { Opsi } from '@/types';

// Radix Select tidak mengizinkan item bernilai '', jadi pilihan "kosong" memakai nilai pengganti.
const KOSONG = '__kosong__';

/**
 * Select sederhana untuk daftar pendek (enum, gedung, ...). Nilai '' = belum dipilih.
 * Isi `kosongLabel` untuk menampilkan pilihan "Semua"/"Tidak ada" yang bernilai ''.
 */
export default function Pilihan({
    id,
    opsi,
    value,
    onChange,
    placeholder = 'Pilih…',
    kosongLabel,
    disabled,
    className,
}: {
    id?: string;
    opsi: Opsi[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    kosongLabel?: string;
    disabled?: boolean;
    className?: string;
}) {
    return (
        <Select
            value={value === '' && kosongLabel ? KOSONG : value}
            onValueChange={(v) => onChange(v === KOSONG ? '' : v)}
            disabled={disabled}
        >
            <SelectTrigger id={id} className={cn('w-full', className)}>
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {kosongLabel && (
                    <SelectItem value={KOSONG}>{kosongLabel}</SelectItem>
                )}
                {opsi.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
