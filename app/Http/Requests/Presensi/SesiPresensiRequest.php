<?php

namespace App\Http\Requests\Presensi;

use App\Enums\JenisSesi;
use App\Enums\KategoriPegawai;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah / ubah jam kerja (PLAN 5.1). Jam memakai format 24 jam "HH:MM" (detik dari klien dibuang).
 * Lokasi sah boleh dikosongkan: diisi gedung unit yang sudah punya area. Bentrok & aturan "sudah dipakai"
 * diperiksa di LayananSesiPresensi.
 */
class SesiPresensiRequest extends FormRequest
{
    private const KOLOM_JAM = ['jam_mulai', 'jam_selesai', 'batas_tepat_waktu'];

    protected function prepareForValidation(): void
    {
        $jam = [];
        foreach (self::KOLOM_JAM as $kolom) {
            $nilai = $this->input($kolom);
            // "6:15" atau "06:15:00" (sebagian browser/klien API) → "06:15".
            if (is_string($nilai) && preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', trim($nilai), $m) === 1) {
                $jam[$kolom] = sprintf('%02d:%s', (int) $m[1], $m[2]);
            }
        }

        $this->merge($jam);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::enum(JenisSesi::class)],
            'kategori' => ['required', 'array', 'min:1'],
            'kategori.*' => ['required', 'distinct', Rule::enum(KategoriPegawai::class)],
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['required', 'integer', 'distinct', Rule::exists('unit', 'id')],
            'hari' => ['required', 'array', 'min:1'],
            'hari.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'batas_tepat_waktu' => ['nullable', 'date_format:H:i', 'after_or_equal:jam_mulai', 'before:jam_selesai'],
            'berlaku_mulai' => [$this->wajibBerlakuMulai() ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'berlaku_sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:berlaku_mulai'],
            'gedung_ids' => ['nullable', 'array'],
            'gedung_ids.*' => ['required', 'integer', 'distinct', Rule::exists('gedung', 'id')],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** "Ganti mulai tanggal…" mewajibkan tanggal mulai berlaku. */
    protected function wajibBerlakuMulai(): bool
    {
        return $this->routeIs('*.ganti');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hari.required' => 'Pilih minimal satu hari.',
            'unit_ids.required' => 'Pilih minimal satu unit.',
            'kategori.required' => 'Pilih guru, karyawan, atau keduanya.',
            'jam_selesai.after' => 'Jam tutup harus setelah jam buka (jendela tidak boleh melewati tengah malam).',
            'batas_tepat_waktu.after_or_equal' => 'Batas tepat waktu harus di dalam jendela.',
            'batas_tepat_waktu.before' => 'Batas tepat waktu harus sebelum jam tutup.',
            'berlaku_mulai.required' => 'Isi tanggal mulai berlakunya jam kerja baru.',
            'berlaku_sampai.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai berlaku.',
            '*.date_format' => 'Format jam harus HH:MM (24 jam), mis. 06:30.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama',
            'kategori.*' => 'kategori',
            'unit_ids' => 'unit',
            'unit_ids.*' => 'unit',
            'hari.*' => 'hari',
            'jam_mulai' => 'jam buka',
            'jam_selesai' => 'jam tutup',
            'batas_tepat_waktu' => 'batas tepat waktu',
            'berlaku_mulai' => 'berlaku mulai',
            'berlaku_sampai' => 'berlaku sampai',
            'gedung_ids' => 'lokasi sah',
            'gedung_ids.*' => 'lokasi sah',
        ];
    }
}
