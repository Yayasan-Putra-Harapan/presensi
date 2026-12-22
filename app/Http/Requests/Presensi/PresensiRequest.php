<?php

namespace App\Http\Requests\Presensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kiriman presensi GPS dari browser / aplikasi mobile (PLAN 4.3 cek 1). Sesi, jam, dan area diperiksa
 * LayananPresensi::catat() memakai jam server.
 */
class PresensiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sesi_presensi_id' => ['required', 'integer', Rule::exists('sesi_presensi', 'id')],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'akurasi' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            // GeolocationPosition.timestamp (ISO 8601). Hanya untuk diagnosis, tidak menentukan status.
            'waktu_perangkat' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sesi_presensi_id.exists' => 'Sesi presensi tidak ditemukan. Muat ulang halaman.',
            'latitude.required' => 'Lokasi GPS belum didapat. Coba ambil lokasi lagi.',
            'longitude.required' => 'Lokasi GPS belum didapat. Coba ambil lokasi lagi.',
        ];
    }
}
