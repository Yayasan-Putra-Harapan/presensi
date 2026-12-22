<?php

namespace App\Http\Requests\Pengaturan;

use App\Enums\JatahCutiPer;
use App\Enums\SatuanCuti;
use App\Models\JenisCuti;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** MODUL SEMENTARA (PLAN 5.6): jenis cuti. */
class JenisCutiRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('kode')) {
            $this->merge(['kode' => mb_strtolower(trim((string) $this->input('kode')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $jenis = $this->route('jenis');

        return [
            'kode' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/', Rule::unique('jenis_cuti', 'kode')->ignore($jenis instanceof JenisCuti ? $jenis : null)],
            'nama' => ['required', 'string', 'max:100'],
            'jatah' => ['nullable', 'integer', 'min:1', 'max:366'],
            'jatah_per' => ['required', Rule::enum(JatahCutiPer::class)],
            'satuan' => ['required', Rule::enum(SatuanCuti::class)],
            'masa_kerja_min_bulan' => ['nullable', 'integer', 'min:0', 'max:600'],
            'status_kepegawaian' => ['nullable', 'array'],
            'status_kepegawaian.*' => ['string', 'max:20'],
            'wajib_bukti' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['kode.regex' => 'Kode hanya huruf kecil, angka, dan garis bawah, mis. tahunan.'];
    }
}
