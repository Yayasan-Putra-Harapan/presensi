<?php

namespace App\Http\Requests\Kepegawaian;

use Illuminate\Foundation\Http\FormRequest;

/** Setujui / tolak pengajuan. Catatan wajib saat menolak. */
class ProsesPengajuanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'catatan' => [$this->route('aksi') === 'tolak' ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['catatan.required' => 'Tulis alasan penolakan supaya pegawai tahu.'];
    }
}
