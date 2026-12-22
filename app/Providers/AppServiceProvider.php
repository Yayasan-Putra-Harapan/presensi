<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\KuotaCutiLokal;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use App\Services\Persetujuan\PenentuPenyetuju;
use App\Services\Persetujuan\PenyetujuLokal;
use App\Services\Sso\KlienSso;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MasterDataClient::class, function (): MasterDataClient {
            if (config('master_data.driver') === 'fake') {
                // Fixture menerima kata sandi yang sama untuk semua akun; jangan pernah aktif di produksi.
                if ($this->app->isProduction()) {
                    throw new RuntimeException('MDM_DRIVER=fake tidak boleh dipakai di produksi. Gunakan MDM_DRIVER=http.');
                }

                return new FakeMasterDataClient(
                    (string) config('master_data.fixtures'),
                    (string) config('master_data.fake_password'),
                );
            }

            $token = config('master_data.token');

            return new HttpMasterDataClient(
                url: (string) config('master_data.url'),
                token: is_string($token) ? $token : null,
                timeout: (int) config('master_data.timeout'),
                perHalaman: (int) config('master_data.per_halaman'),
                namaPerangkat: (string) config('master_data.nama_perangkat'),
            );
        });

        $this->app->bind(KlienSso::class, fn (): KlienSso => KlienSso::dariConfig((array) config('sso')));

        // Modul sementara (PLAN 7.5): ganti implementasi di sini saat penyetuju / kuota cuti dipindah.
        // PenyetujuLokal menyimpan hasil baca selama satu objek, jadi sengaja bukan singleton (G23).
        $this->app->bind(PenentuPenyetuju::class, PenyetujuLokal::class);
        $this->app->bind(SumberKuotaCuti::class, KuotaCutiLokal::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $this->configureDefaults();
        $this->configureGates();
        $this->configureRateLimiting();
    }

    /**
     * Login dibatasi 5 percobaan per menit per kombinasi identitas (email/NIP) + IP.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower(trim((string) ($request->input('login') ?? $request->input('email')))).'|'.$request->ip(),
        ));
    }

    /**
     * Hak akses menu (PLAN 3.2), dipakai route (middleware can:...) dan klien (prop/field `can`).
     * Aturan cakupan data (unit mana, pegawai siapa) tetap di CakupanPetugas.
     */
    protected function configureGates(): void
    {
        $cakupan = fn (): CakupanPetugas => $this->app->make(CakupanPetugas::class);

        Gate::define('presensi-mandiri', fn (User $user) => $user->wajibPresensi()
            ? Response::allow()
            : Response::deny('Menu ini untuk pegawai yang wajib presensi.'));

        // Admin & sdm: mengubah jam kerja, hari libur, penyetuju, jenis cuti, kuota.
        Gate::define('kelola-pengaturan', fn (User $user) => $cakupan()->pengelola($user));
        // Jam kerja & hari libur: dilihat juga pimpinan, penyetuju unit, kepala unit.
        Gate::define('lihat-jam-kerja', fn (User $user) => $cakupan()->pengelola($user) || $cakupan()->bolehPantau($user));
        // Penyetuju & jenis cuti: dilihat pimpinan.
        Gate::define('lihat-penyetuju', fn (User $user) => $cakupan()->pengelola($user) || $user->pimpinan());

        Gate::define('pantau', fn (User $user) => $cakupan()->bolehPantau($user));
        Gate::define('persetujuan', fn (User $user) => $cakupan()->bolehMembukaPersetujuan($user));
        // Koreksi langsung & dinas luar massal: admin, sdm, penyetuju unit.
        Gate::define('koreksi-langsung', fn (User $user) => $cakupan()->pengelola($user) || app(PenentuPenyetuju::class)->unitYangDisetujui($user) !== []);

        // Hasil deteksi anomali menyangkut dugaan kecurangan: hanya admin & sdm.
        Gate::define('deteksi-anomali', fn (User $user) => $cakupan()->pengelola($user));

        Gate::define('lihat-gedung', fn (User $user) => $user->punyaRole(Role::Admin, Role::Sdm));
        Gate::define('lihat-pengguna', fn (User $user) => $user->punyaRole(Role::Admin, Role::Sdm));
        Gate::define('kelola-pengguna', fn (User $user) => $user->punyaRole(Role::Admin));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
