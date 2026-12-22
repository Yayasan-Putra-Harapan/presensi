<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi sistem-ke-sistem untuk aplikasi yayasan lain (Keuangan, BI Dashboard), PLAN 7.3: token
 * statis per aplikasi dari config/integrasi.php, dibandingkan dengan waktu konstan. Bukan akun pengguna.
 * Nama aplikasi yang cocok disimpan di atribut request `integrasi` (untuk log).
 *
 * Pemakaian: ->middleware('integrasi:keuangan,bi_dashboard')
 */
class TokenIntegrasi
{
    public function handle(Request $request, Closure $next, string ...$aplikasi): Response
    {
        $dikirim = (string) $request->bearerToken();
        $aktif = false;

        foreach ($aplikasi as $app) {
            /** @var list<string> $token */
            $token = (array) config("integrasi.{$app}.token", []);
            $aktif = $aktif || $token !== [];

            foreach ($token as $t) {
                if ($dikirim !== '' && hash_equals($t, $dikirim)) {
                    $request->attributes->set('integrasi', $app);

                    return $next($request);
                }
            }
        }

        if (! $aktif) {
            return response()->json(['message' => 'Integrasi ini belum diaktifkan di Presensi Pegawai.'], 503);
        }

        return response()->json(['message' => 'Token integrasi tidak valid.'], 401);
    }
}
