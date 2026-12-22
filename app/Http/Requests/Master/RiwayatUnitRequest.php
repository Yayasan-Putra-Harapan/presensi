<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

/** Admin membetulkan tanggal mutasi/keluar di riwayat unit (PLAN 4.2, M3). */
class RiwayatUnitRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.'];
    }
}
