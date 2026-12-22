<?php

namespace App\Http\Requests\Akun;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `login` = NIP/NUPTK/email pegawai (diperiksa Master Data), atau email akun admin lokal.
 */
class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['login' => trim((string) ($this->input('login') ?? $this->input('email') ?? ''))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'perangkat' => ['nullable', 'string', 'max:100'],
            'ingat' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['login.required' => 'NIP atau email wajib diisi.'];
    }
}
