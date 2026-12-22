<?php

namespace App\Http\Requests\Kepegawaian;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pegawai mengajukan koreksi untuk sesi berstatus alpa (PLAN 5.7). */
class PengajuanKoreksiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sesi_presensi_id' => ['required', 'integer', Rule::exists('sesi_presensi', 'id')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jam_klaim' => ['nullable', 'regex:/^\d{1,2}[:.]\d{2}$/'],
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
            'bukti' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jam_klaim.regex' => 'Format jam HH:MM, mis. 14:10.',
            'alasan.required' => 'Jelaskan mengapa presensi tidak tercatat (mis. lupa, GPS gagal).',
            'alasan.min' => 'Tulis alasan yang jelas (minimal 5 huruf).',
        ];
    }
}
