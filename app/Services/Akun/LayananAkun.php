<?php

namespace App\Services\Akun;

use App\Enums\SumberRiwayatUnit;
use App\Exceptions\AksiDitolak;
use App\Models\User;
use App\Services\MasterData\AkunNonaktif;
use App\Services\MasterData\CerminPegawai;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\KredensialDitolak;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\MasterDataTidakTersedia;
use App\Services\MasterData\PenjagaSumber;
use App\Services\MasterData\RingkasanSinkron;
use App\Services\Sso\KlaimSso;
use App\Support\Hasil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login, profil, dan kata sandi (PLAN 4.1). Dipakai API (token Sanctum) dan Web (session).
 *
 * Login:
 *  1. Email cocok dengan akun lokal (admin IT, bukan dari Master Data) → kata sandi diperiksa di sini.
 *  2. Selain itu → diteruskan ke POST /auth/login Master Data (token MDM langsung dicabut klien).
 *     Hanya akun pegawai (karyawan_id terisi) yang diterima; siswa, orang tua, dan akun backoffice MDM
 *     ditolak. Lalu masuk() menyalin pegawainya ke cermin. Kata sandi pegawai tidak pernah disimpan.
 *
 *  3. Lewat SSO (PLAN 4.6) → identitas dari id_token, akunnya ditarik dari GET /users/{id} Master Data.
 *
 * masuk() adalah titik temu login form dan SSO: keduanya hanya berbeda cara mendapatkan PenggunaMaster.
 */
final class LayananAkun
{
    public function __construct(
        private readonly MasterDataClient $master,
        private readonly CerminPegawai $cermin,
        private readonly PenjagaSumber $penjaga,
    ) {}

    /**
     * @throws ValidationException kredensial salah / akun nonaktif / bukan pegawai (field `login`)
     * @throws MasterDataTidakTersedia Master Data tidak bisa dihubungi
     */
    public function periksaLogin(string $login, string $password): User
    {
        $lokal = User::query()
            ->whereNull('master_karyawan_id')
            ->where('email', Str::lower(trim($login)))
            ->first();

        $user = $lokal !== null ? $this->masukLokal($lokal, $password) : $this->masukLewatMaster($login, $password);

        return $this->pastikanAktif($user);
    }

    /**
     * Akun Master Data yang sudah terverifikasi (lewat form login atau SSO) → pegawai di cermin.
     *
     * @throws ValidationException bukan pegawai / data unit bentrok / isi database dari sumber lain (PenjagaSumber)
     */
    public function masuk(PenggunaMaster $akun): User
    {
        // Database demo (fixture) + server sungguhan: identitas asli bisa jatuh ke riwayat pegawai demo.
        if (($bentrok = $this->penjaga->bentrok()) !== null) {
            report(new MasterDataTidakTersedia($bentrok));

            throw ValidationException::withMessages([
                'login' => 'Login pegawai belum bisa dipakai karena data aplikasi belum sesuai dengan Master Data. Hubungi admin aplikasi.',
            ]);
        }

        if (! $akun->pegawai() || $akun->karyawan === null) {
            throw ValidationException::withMessages([
                'login' => "Aplikasi ini untuk guru & karyawan. Akun Anda terdaftar di Master Data sebagai {$akun->jenisBukanPegawai()}.",
            ]);
        }

        $catat = new RingkasanSinkron;
        $user = $this->cermin->simpan($akun->karyawan, $catat, SumberRiwayatUnit::Login, $akun->id, $akun->aktif);

        if ($user === null) {
            throw ValidationException::withMessages(['login' => 'Data kepegawaian Anda di Master Data berstatus tidak aktif. Hubungi admin yayasan.']);
        }

        return $this->pastikanAktif($user);
    }

    /**
     * Identitas dari id_token SSO (sudah diverifikasi KlienSso) → pegawai di cermin (PLAN 4.6).
     *
     * Akunnya ditarik ulang dari Master Data (GET /users/{id}) supaya penolakan akun non-pegawai, unit, dan
     * status sama dengan login form. Bila Master Data sedang mati, pegawai yang sudah pernah masuk (cermin
     * dengan master_user_id) tetap boleh masuk karena identitasnya sudah dijamin SSO.
     *
     * @throws ValidationException akun tidak ada / nonaktif / bukan pegawai
     * @throws MasterDataTidakTersedia Master Data mati dan pegawai belum pernah masuk
     */
    public function masukLewatSso(KlaimSso $klaim): User
    {
        if ($klaim->aktif === false) {
            throw $this->nonaktifDiMaster();
        }

        try {
            $akun = $this->master->akun($klaim->masterUserId);
        } catch (MasterDataTidakTersedia $e) {
            $cermin = User::query()->where('master_user_id', $klaim->masterUserId)->first();

            if ($cermin === null) {
                throw $e;
            }

            report($e);

            return $this->pastikanAktif($cermin);
        }

        if ($akun === null) {
            throw ValidationException::withMessages(['login' => 'Akun Anda tidak ditemukan di Master Data. Hubungi admin yayasan.']);
        }

        if (! $akun->aktif) {
            throw $this->nonaktifDiMaster();
        }

        return $this->masuk($akun);
    }

    /**
     * @param  array<string, mixed>  $data  hasil ProfilRequest (kolom terkunci sudah tidak ada)
     * @return Hasil<User>
     */
    public function perbaruiProfil(User $user, array $data): Hasil
    {
        $user->update($data);

        return new Hasil('Profil diperbarui.', $user);
    }

    /**
     * @throws AksiDitolak akun Master Data
     * @throws ValidationException kata sandi lama salah
     */
    public function gantiKataSandi(User $user, string $lama, string $baru): void
    {
        if ($user->dariMaster()) {
            throw new AksiDitolak('Kata sandi akun ini dikelola Master Data. Minta admin Master Data yayasan untuk menggantinya.');
        }

        if (! Hash::check($lama, (string) $user->password)) {
            throw ValidationException::withMessages(['kata_sandi_lama' => 'Kata sandi lama salah.']);
        }

        $user->update(['password' => $baru]);
    }

    /**
     * Cabut semua token API dan sesi web lain milik pengguna, kecuali yang sedang dipakai.
     */
    public function keluarkanPerangkatLain(User $user, ?int $tokenKini = null, ?string $sesiKini = null): void
    {
        $user->tokens()->when($tokenKini !== null, fn ($q) => $q->whereKeyNot($tokenKini))->delete();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($sesiKini !== null, fn ($q) => $q->where('id', '!=', $sesiKini))
                ->delete();
        }
    }

    private function pastikanAktif(User $user): User
    {
        if (! $user->is_active) {
            $alasan = $user->status_master !== null && ! $user->status_master->aktif() ? " ({$user->status_master->label()})" : '';

            throw ValidationException::withMessages(['login' => "Akun Anda dinonaktifkan{$alasan}. Hubungi admin yayasan."]);
        }

        return $user;
    }

    private function masukLokal(User $user, string $password): User
    {
        if ($user->password === null || ! Hash::check($password, $user->password)) {
            throw $this->kredensialSalah();
        }

        return $user;
    }

    private function masukLewatMaster(string $login, string $password): User
    {
        try {
            $akun = $this->master->login($login, $password);
        } catch (KredensialDitolak) {
            throw $this->kredensialSalah();
        } catch (AkunNonaktif) {
            throw $this->nonaktifDiMaster();
        }

        return $this->masuk($akun);
    }

    private function kredensialSalah(): ValidationException
    {
        return ValidationException::withMessages(['login' => 'NIP/email atau kata sandi salah.']);
    }

    private function nonaktifDiMaster(): ValidationException
    {
        return ValidationException::withMessages(['login' => 'Akun Anda berstatus non-aktif di Master Data. Hubungi admin yayasan.']);
    }
}
