<?php

namespace App\Http\Requests\Akun;

use App\Models\User;
use App\Support\KolomMaster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Profil sendiri: nama, email, nomor HP. Kolom yang dikelola Master Data ditolak bila diubah.
 */
class ProfilRequest extends FormRequest
{
    private function akun(): User
    {
        $user = $this->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => Str::lower((string) $this->input('email'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::except([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->akun())],
        ], $this->akun()->kolomTerkunci());
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (KolomMaster::perubahan($this->all(), $this->akun(), $this->akun()->kolomTerkunci()) as $kolom => $pesan) {
                $validator->errors()->add($kolom, $pesan);
            }
        }];
    }
}
