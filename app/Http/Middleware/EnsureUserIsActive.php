<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang sudah dinonaktifkan (oleh admin atau sinkronisasi Master Data) langsung dikeluarkan:
 *   API -> token dicabut, 401 (klien mana pun otomatis keluar)
 *   Web -> sesi diakhiri, diarahkan ke halaman login
 */
class EnsureUserIsActive
{
    private const PESAN = 'Akun Anda dinonaktifkan. Hubungi admin yayasan.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->is_active) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            $user->currentAccessToken()->delete();

            abort(401, self::PESAN);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::flash('toast', ['jenis' => 'error', 'pesan' => self::PESAN]);

        return redirect()->route('login');
    }
}
