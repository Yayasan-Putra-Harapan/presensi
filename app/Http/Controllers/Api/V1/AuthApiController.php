<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Akun\KataSandiRequest;
use App\Http\Requests\Akun\LoginRequest;
use App\Http\Resources\AkunResource;
use App\Services\Akun\LayananAkun;
use App\Services\MasterData\MasterDataTidakTersedia;
use App\Services\MasterData\ProfilMasterPegawai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Login berbasis token (Laravel Sanctum). Token dikirim klien di header `Authorization: Bearer <token>`.
 */
class AuthApiController extends ApiController
{
    public function __construct(private readonly LayananAkun $akun) {}

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $user = $this->akun->periksaLogin((string) $request->validated('login'), (string) $request->validated('password'));
        } catch (MasterDataTidakTersedia $e) {
            report($e);
            abort(503, 'Server Master Data sedang tidak dapat dihubungi, jadi login belum bisa diperiksa. Coba lagi beberapa saat lagi.');
        }

        // Nama token = perangkat/klien (web, android, ...) agar mudah dilacak & dicabut.
        $token = $user->createToken((string) ($request->validated('perangkat') ?? 'api'))->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in_minutes' => config('sanctum.expiration'),
            'user' => new AkunResource($user),
        ]);
    }

    public function me(Request $request): AkunResource
    {
        return new AkunResource($this->pengguna($request));
    }

    /** Detail pegawai dari API Master Data (tidak disimpan). */
    public function profilMaster(Request $request, ProfilMasterPegawai $master): JsonResponse
    {
        return response()->json(['data' => $master->untuk($this->pengguna($request))]);
    }

    /** Cabut token yang dipakai request ini (keluar dari perangkat ini saja). */
    public function logout(Request $request): JsonResponse
    {
        $this->pengguna($request)->currentAccessToken()->delete();

        return $this->pesan('Berhasil keluar.');
    }

    /** Ganti kata sandi (akun lokal); token di perangkat lain dicabut. */
    public function password(KataSandiRequest $request): JsonResponse
    {
        $user = $this->pengguna($request);
        $this->akun->gantiKataSandi($user, (string) $request->validated('kata_sandi_lama'), (string) $request->validated('password'));
        $this->akun->keluarkanPerangkatLain($user, (int) $user->currentAccessToken()->getKey());

        return $this->pesan('Kata sandi diganti. Perangkat lain telah dikeluarkan.');
    }
}
