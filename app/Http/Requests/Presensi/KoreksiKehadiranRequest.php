<?php

namespace App\Http\Requests\Presensi;

use App\Enums\Kehadiran;
use App\Models\KoreksiKehadiran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Koreksi langsung satu (pegawai, sesi, tanggal). Batas H+n & cakupan diperiksa CakupanPetugas. */
class KoreksiKehadiranRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'sesi_presensi_id' => ['required', 'integer', Rule::exists('sesi_presensi', 'id')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(array_map(fn (Kehadiran $k) => $k->value, KoreksiKehadiran::STATUS))],
            'jam' => ['nullable', 'regex:/^\d{1,2}[:.]\d{2}$/'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Pilih Hadir, Dinas luar, Izin, Sakit, Cuti, atau Alpa.',
            'jam.regex' => 'Format jam HH:MM, mis. 07:05.',
            'alasan.required' => 'Alasan koreksi wajib diisi (mis. HP mati, GPS gagal padahal hadir).',
            'alasan.min' => 'Tulis alasan yang jelas (minimal 5 huruf).',
        ];
    }
}
