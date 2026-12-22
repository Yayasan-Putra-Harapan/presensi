<?php

namespace App\Http\Requests\Kepegawaian;

use App\Enums\JenisIzin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajukan / ubah izin, sakit, cuti, atau dinas luar (PLAN 5.4). Jam kosong = hari penuh; cuti selalu hari
 * penuh. Kuota, susulan H+n, tumpang tindih, dan bukti wajib diperiksa LayananIzinPegawai.
 * Ubah dikirim sebagai POST multipart (berkas tidak bisa lewat PUT di PHP).
 */
class IzinPegawaiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::enum(JenisIzin::class)],
            'jenis_cuti_id' => ['nullable', 'required_if:jenis,cuti', 'integer', Rule::exists('jenis_cuti', 'id')],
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
            'jenis_cuti_id.required_if' => 'Pilih jenis cuti.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            '*.regex' => 'Format jam HH:MM, mis. 07:00.',
            'alasan.min' => 'Tulis alasan yang jelas (minimal 5 huruf).',
            'bukti.mimes' => 'Bukti berupa foto (JPG/PNG/WEBP) atau PDF.',
            'bukti.max' => 'Ukuran bukti paling besar 5 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tanggal_mulai' => 'tanggal mulai', 'tanggal_selesai' => 'tanggal selesai', 'jam_mulai' => 'jam mulai', 'jam_selesai' => 'jam selesai'];
    }
}
