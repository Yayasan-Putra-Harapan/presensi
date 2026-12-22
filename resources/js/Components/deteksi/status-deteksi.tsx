import { Deferred } from '@inertiajs/react';
import { Play } from 'lucide-react';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatWaktu } from '@/lib/format';
import type { Opsi, StatusMingguDeteksi, StatusMl } from '@/types';

/**
 * Pilihan minggu + tombol jalankan deteksi untuk minggu itu. Pasang dengan `key={minggu}` supaya isian
 * formulir ikut minggu yang dipilih.
 */
export function PilihMinggu({
    minggu,
    opsi,
    onGanti,
}: {
    minggu: string;
    opsi: Opsi[];
    onGanti: (minggu: string) => void;
}) {
    const form = useForm({ minggu });

    return (
        <>
            <Pilihan
                className="w-48"
                value={minggu}
                onChange={onGanti}
                opsi={opsi}
            />
            <Button
                variant="outline"
                disabled={form.processing}
                onClick={() => form.submit(endpoint.deteksi.jalankan())}
            >
                <Play /> {form.processing ? 'Memproses…' : 'Jalankan deteksi'}
            </Button>
        </>
    );
}

/** Ringkasan batch terakhir minggu itu + status ml-service. */
export function StatusDeteksi({
    status,
    ml,
}: {
    status: StatusMingguDeteksi;
    ml?: StatusMl;
}) {
    const baris = [status.fake_gps, status.titip_absen];

    return (
        <div className="flex flex-col gap-1 rounded-lg border bg-muted/30 px-3 py-2 text-xs text-muted-foreground">
            {baris.every((b) => b === null) && (
                <span>
                    Minggu ini belum dideteksi. Deteksi otomatis berjalan tiap
                    Senin 00.01 untuk minggu sebelumnya.
                </span>
            )}
            {baris.map(
                (b) =>
                    b && (
                        <span
                            key={b.id}
                            className="flex flex-wrap items-center gap-2"
                        >
                            <StatusBadge
                                status={b.status}
                                label={b.status_label}
                            />
                            <span className="font-medium text-foreground">
                                {b.jenis_label}
                            </span>
                            <span>
                                {formatWaktu(b.mulai_at)} · {b.pemicu}
                                {b.model_versi && ` · model ${b.model_versi}`}
                            </span>
                            {b.pesan && <span>{b.pesan}</span>}
                        </span>
                    ),
            )}
            <Deferred data="ml" fallback={<span>Memeriksa layanan ML…</span>}>
                {ml !== undefined ? (
                    <span>
                        Layanan ML ({ml.url}):{' '}
                        {ml.sehat === null
                            ? 'tidak dapat dihubungi'
                            : ml.sehat.model_siap
                              ? `siap, model ${ml.sehat.model_versi}`
                              : 'berjalan, model belum dilatih'}
                    </span>
                ) : null}
            </Deferred>
        </div>
    );
}
