import FormField from '@/Components/form-field';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { useForm } from '@/hooks/use-form';
import type { Endpoint } from '@/lib/endpoint';
import { formatWaktu } from '@/lib/format';
import type { HasilTinjauan, Opsi } from '@/types';

/**
 * Tinjauan admin atas hasil deteksi. Keputusan ini tidak mengubah kehadiran pegawai; ia menjadi label
 * data riil untuk melatih ulang model (presensi:ekspor-dataset).
 */
export default function FormTinjauan({
    endpoint,
    opsi,
    sekarang,
}: {
    endpoint: Endpoint;
    opsi: Opsi[];
    sekarang: {
        tinjauan: HasilTinjauan | null;
        tinjauan_label: string | null;
        catatan_tinjauan: string | null;
        peninjau: string | null;
        ditinjau_at: string | null;
    };
}) {
    const form = useForm({
        tinjauan: sekarang.tinjauan ?? '',
        catatan: sekarang.catatan_tinjauan ?? '',
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-sm">Tinjauan</CardTitle>
                {sekarang.tinjauan && (
                    <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <StatusBadge
                            status={sekarang.tinjauan}
                            label={sekarang.tinjauan_label ?? ''}
                        />
                        oleh {sekarang.peninjau ?? '-'} ·{' '}
                        {formatWaktu(sekarang.ditinjau_at)}
                    </p>
                )}
            </CardHeader>
            <CardContent>
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.submit(endpoint);
                    }}
                >
                    <FormField label="Hasil" error={form.errors.tinjauan}>
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            value={form.data.tinjauan}
                            onValueChange={(v) =>
                                v && form.setData('tinjauan', v)
                            }
                            className="justify-start"
                        >
                            {opsi.map((o) => (
                                <ToggleGroupItem
                                    key={o.value}
                                    value={o.value}
                                    className="px-3 text-xs"
                                >
                                    {o.label}
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                    </FormField>
                    <FormField
                        label="Catatan"
                        htmlFor="catatan"
                        error={form.errors.catatan}
                        hint="Mis. hasil klarifikasi dengan pegawai atau kepala unit."
                    >
                        <Textarea
                            id="catatan"
                            rows={3}
                            maxLength={1000}
                            value={form.data.catatan}
                            onChange={(e) =>
                                form.setData('catatan', e.target.value)
                            }
                        />
                    </FormField>
                    <Button
                        type="submit"
                        disabled={form.processing || form.data.tinjauan === ''}
                        className="self-start"
                    >
                        Simpan tinjauan
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}
