import { Paperclip, X } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

/** Pilih berkas bukti (foto/PDF, maks. 5 MB). Kamera HP bisa dipakai lewat pemilih berkas. */
export default function InputBukti({
    id,
    value,
    onChange,
    sudahAda,
}: {
    id: string;
    value: File | null;
    onChange: (file: File | null) => void;
    /** Pengajuan yang diubah sudah punya bukti; mengosongkan berarti tetap memakai yang lama. */
    sudahAda?: boolean;
}) {
    const ref = useRef<HTMLInputElement>(null);

    return (
        <div className="flex items-center gap-2">
            <Input
                ref={ref}
                id={id}
                type="file"
                accept="image/jpeg,image/png,image/webp,application/pdf"
                onChange={(e) => onChange(e.target.files?.[0] ?? null)}
                className="hidden"
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => ref.current?.click()}
            >
                <Paperclip /> {value ? 'Ganti berkas' : 'Pilih berkas'}
            </Button>
            <span className="min-w-0 truncate text-xs text-muted-foreground">
                {value
                    ? value.name
                    : sudahAda
                      ? 'Bukti sebelumnya tetap dipakai'
                      : 'Foto atau PDF, maks. 5 MB'}
            </span>
            {value && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    aria-label="Hapus berkas"
                    onClick={() => {
                        onChange(null);
                        if (ref.current) ref.current.value = '';
                    }}
                >
                    <X />
                </Button>
            )}
        </div>
    );
}
