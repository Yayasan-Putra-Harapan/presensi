<?php

namespace App\Http\Requests\Kepegawaian;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dinas luar massal untuk satu surat tugas (PLAN 5.4). */
class DinasMassalRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:200'],
            'user_ids.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')],
            'tanggal_mulai' => ['required', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai'],
            'jam_mulai' => ['nullable', 'regex:/^\d{1,2}[:.]\d{2}$/'],
            'jam_selesai' => ['nullable', 'regex:/^\d{1,2}[:.]\d{2}$/'],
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
            'user_ids.required' => 'Pilih pegawai yang berdinas.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            '*.regex' => 'Format jam HH:MM, mis. 07:00.',
            'alasan.required' => 'Tulis keperluan dinas (mis. nomor & perihal surat tugas).',
        ];
    }
}
