<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** MODUL SEMENTARA (PLAN 5.6): penyesuaian kuota cuti (+/- hari) dengan alasan. */
class PenyesuaianKuotaRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'jenis_cuti_id' => ['required', 'integer', Rule::exists('jenis_cuti', 'id')],
            'periode' => ['required', 'integer', 'min:2000', 'max:2100'],
            'jumlah' => ['required', 'integer', 'between:-366,366', 'not_in:0'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jumlah.not_in' => 'Jumlah tidak boleh 0. Isi positif untuk menambah, negatif untuk mengurangi.',
            'alasan.required' => 'Tulis alasannya, mis. sisa tahun lalu, pro-rata pegawai baru, cuti bersama.',
        ];
    }
}
