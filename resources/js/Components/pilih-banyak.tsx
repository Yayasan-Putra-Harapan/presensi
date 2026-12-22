import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { cn } from '@/lib/utils';
import type { Opsi } from '@/types';

/** Pilihan banyak berbentuk tombol (unit, kategori, hari, gedung). Opsi `nonaktif` tidak bisa dipilih. */
export default function PilihBanyak({
    opsi,
    value,
    onChange,
    label,
    className,
}: {
    opsi: (Opsi & { nonaktif?: boolean; keterangan?: string })[];
    value: string[];
    onChange: (value: string[]) => void;
    label: string;
    className?: string;
}) {
    return (
        <ToggleGroup
            type="multiple"
            variant="outline"
            aria-label={label}
            value={value}
            onValueChange={onChange}
            className={cn(
                'flex w-full flex-wrap justify-start gap-1.5 data-[variant=outline]:shadow-none',
                className,
            )}
        >
            {opsi.map((o) => (
                <ToggleGroupItem
                    key={o.value}
                    value={o.value}
                    disabled={o.nonaktif && !value.includes(o.value)}
                    title={o.keterangan}
                    className="h-8 flex-none rounded-md border px-3 text-xs text-muted-foreground data-[state=on]:border-foreground data-[state=on]:bg-primary data-[state=on]:text-primary-foreground data-[variant=outline]:border-l"
                >
                    {o.label}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
