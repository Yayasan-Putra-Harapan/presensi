<?php

namespace App\Http\Requests\Master;

use App\Enums\Role;
use App\Models\User;
use App\Support\KolomMaster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Tambah akun admin lokal / ubah pengguna (PLAN 3.1).
 *
 * Pegawai Master Data: hanya `role` (kosong / sdm) dan `wajib_presensi`; identitas, status aktif, dan
 * kata sandi ditolak bila diubah. Akun lokal (admin IT): nama, email, status, kata sandi.
 */
class PenggunaRequest extends FormRequest
{
    public function pengguna(): User
    {
        $pengguna = $this->route('pengguna');

        return $pengguna instanceof User ? $pengguna : new User;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email') && ! $this->pengguna()->dariMaster()) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }
        if ($this->input('role') === '') {
            $this->merge(['role' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->pengguna()->dariMaster()) {
            return [
                'role' => ['nullable', Rule::in([Role::Sdm->value])],
                'wajib_presensi' => ['required', 'boolean'],
            ];
        }

        $pengguna = $this->pengguna();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($pengguna)],
            'is_active' => ['required', 'boolean'],
            'password' => [$pengguna->exists ? 'nullable' : 'required', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'Pegawai hanya bisa diberi hak SDM. Admin adalah akun lokal IT yayasan.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $pengguna = $this->pengguna();

            foreach (KolomMaster::perubahan($this->all(), $pengguna, $pengguna->kolomTerkunci()) as $kolom => $pesan) {
                $validator->errors()->add($kolom, $pesan);
            }
        }];
    }
}
