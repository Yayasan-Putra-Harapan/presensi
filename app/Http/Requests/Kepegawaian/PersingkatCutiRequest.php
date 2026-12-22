<?php

namespace App\Http\Requests\Kepegawaian;

use Illuminate\Foundation\Http\FormRequest;

/** sdm mempersingkat cuti yang sudah disetujui (PLAN 5.6). */
class PersingkatCutiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal_selesai' => ['required', 'date_format:Y-m-d'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
