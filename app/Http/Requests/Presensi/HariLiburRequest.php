<?php

namespace App\Http\Requests\Presensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Hari libur; `unit_ids` kosong = libur semua unit. */
class HariLiburRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'keterangan' => ['required', 'string', 'max:255'],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['required', 'integer', 'distinct', Rule::exists('unit', 'id')],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $v) {
                $mulai = strtotime((string) $this->input('mulai'));
                $selesai = strtotime((string) $this->input('selesai'));
                if ($mulai !== false && $selesai !== false && ($selesai - $mulai) / 86400 > 120) {
                    $v->errors()->add('selesai', 'Satu hari libur paling lama 120 hari. Pecah menjadi beberapa libur.');
                }
            },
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
