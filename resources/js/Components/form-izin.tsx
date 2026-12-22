import FormField from '@/Components/form-field';
import InputBukti from '@/Components/input-bukti';
import Pilihan from '@/Components/pilihan';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import type { JenisCutiPegawai, JenisIzin } from '@/types';

export type DataIzin = {
    jenis: JenisIzin;
    jenis_cuti_id: string;
    tanggal_mulai: string;
    tanggal_selesai: string;
    jam_mulai: string;
    jam_selesai: string;
    alasan: string;
    bukti: File | null;
};

const JENIS: { value: JenisIzin; label: string; keterangan: string }[] = [
    {
        value: 'sakit',
        label: 'Sakit',
        keterangan: 'Sakit atau kontrol dokter. Lampirkan surat dokter/foto.',
    },
    {
        value: 'izin',
        label: 'Izin',
        keterangan:
            'Keperluan keluarga, datang terlambat, atau pulang cepat (isi jamnya). Lampirkan bukti.',
    },
    {
        value: 'cuti',
        label: 'Cuti',
        keterangan: 'Selalu hari penuh; memotong kuota sesuai jenis cuti.',
    },
    {
        value: 'dinas_luar',
        label: 'Dinas luar',
        keterangan: 'Pelatihan, lomba, rapat dinas. Lampirkan surat tugas.',
    },
];

/** Isian bersama ajukan & ubah izin/sakit/cuti/dinas luar. */
export default function FormIzin({
    data,
    setData,
    errors,
    jenisCuti,
    sudahAdaBukti,
}: {
    data: DataIzin;
    setData: <K extends keyof DataIzin>(kunci: K, nilai: DataIzin[K]) => void;
    errors: Partial<Record<string, string>>;
    jenisCuti: JenisCutiPegawai[];
    sudahAdaBukti?: boolean;
}) {
    const cuti = data.jenis === 'cuti';
    const terpilih = jenisCuti.find((j) => String(j.id) === data.jenis_cuti_id);
    const buktiWajib = cuti ? Boolean(terpilih?.wajib_bukti) : true;

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2 sm:col-span-2">
                <ToggleGroup
                    type="single"
                    variant="outline"
                    aria-label="Jenis"
                    className="grid w-full grid-cols-2 sm:grid-cols-4"
                    value={data.jenis}
                    onValueChange={(v) => v && setData('jenis', v as JenisIzin)}
                >
                    {JENIS.map((j) => (
                        <ToggleGroupItem
                            key={j.value}
                            value={j.value}
                            className="data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                        >
                            {j.label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <p className="text-xs text-muted-foreground">
                    {JENIS.find((j) => j.value === data.jenis)?.keterangan}
                </p>
            </div>

            {cuti && (
                <FormField
                    label="Jenis cuti"
                    htmlFor="jenis_cuti_id"
                    error={errors.jenis_cuti_id}
                    className="sm:col-span-2"
                    hint={
                        terpilih
                            ? terpilih.berhak
                                ? `${terpilih.jatah ? `Maks. ${terpilih.jatah} ${terpilih.satuan_label.toLowerCase()} ${terpilih.jatah_per === 'periode' ? 'per periode' : 'per pengajuan'}` : 'Tanpa batas'}${terpilih.keterangan ? ` · ${terpilih.keterangan}` : ''}`
                                : terpilih.alasan
                            : undefined
                    }
                >
                    <Pilihan
                        id="jenis_cuti_id"
                        value={data.jenis_cuti_id}
                        onChange={(v) => setData('jenis_cuti_id', v)}
                        opsi={jenisCuti.map((j) => ({
                            value: String(j.id),
                            label: j.berhak
                                ? j.nama
                                : `${j.nama} (belum berhak)`,
                        }))}
                    />
                </FormField>
            )}

            <FormField
                label="Tanggal mulai"
                htmlFor="tanggal_mulai"
                error={errors.tanggal_mulai}
            >
                <Input
                    id="tanggal_mulai"
                    type="date"
                    value={data.tanggal_mulai}
                    onChange={(e) => {
                        setData('tanggal_mulai', e.target.value);
                        if (data.tanggal_selesai < e.target.value)
                            setData('tanggal_selesai', e.target.value);
                    }}
                    required
                />
            </FormField>
            <FormField
                label="Tanggal selesai"
                htmlFor="tanggal_selesai"
                error={errors.tanggal_selesai}
            >
                <Input
                    id="tanggal_selesai"
                    type="date"
                    value={data.tanggal_selesai}
                    min={data.tanggal_mulai}
                    onChange={(e) => setData('tanggal_selesai', e.target.value)}
                    required
                />
            </FormField>

            {!cuti && (
                <>
                    <FormField
                        label="Jam mulai (opsional)"
                        htmlFor="jam_mulai"
                        error={errors.jam_mulai}
                        hint="Kosong = sejak awal hari"
                    >
                        <Input
                            id="jam_mulai"
                            type="time"
                            value={data.jam_mulai}
                            onChange={(e) =>
                                setData('jam_mulai', e.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="Jam selesai (opsional)"
                        htmlFor="jam_selesai"
                        error={errors.jam_selesai}
                        hint="Kosong = sampai akhir hari"
                    >
                        <Input
                            id="jam_selesai"
                            type="time"
                            value={data.jam_selesai}
                            onChange={(e) =>
                                setData('jam_selesai', e.target.value)
                            }
                        />
                    </FormField>
                </>
            )}

            <FormField
                label="Alasan"
                htmlFor="alasan"
                error={errors.alasan}
                className="sm:col-span-2"
            >
                <Textarea
                    id="alasan"
                    value={data.alasan}
                    onChange={(e) => setData('alasan', e.target.value)}
                    required
                    placeholder={
                        data.jenis === 'dinas_luar'
                            ? 'mis. Pelatihan kurikulum, surat tugas no. …'
                            : 'Jelaskan singkat'
                    }
                />
            </FormField>

            <FormField
                label={buktiWajib ? 'Bukti (wajib)' : 'Bukti (opsional)'}
                htmlFor="bukti"
                error={errors.bukti}
                className="sm:col-span-2"
            >
                <InputBukti
                    id="bukti"
                    value={data.bukti}
                    onChange={(f) => setData('bukti', f)}
                    sudahAda={sudahAdaBukti}
                />
            </FormField>
        </div>
    );
}
