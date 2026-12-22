<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** MODUL SEMENTARA (PLAN 5.5): menunjuk penyetuju unit. */
class PenyetujuUnitRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('unit', 'id')],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['user_id.required' => 'Pilih pegawai yang ditunjuk.'];
    }
}
