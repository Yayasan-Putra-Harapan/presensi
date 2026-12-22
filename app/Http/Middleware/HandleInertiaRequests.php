<?php

namespace App\Http\Middleware;

use App\Http\Resources\AkunResource;
use App\Models\User;
use App\Services\Referensi;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Props bersama semua halaman Inertia:
 *   auth.user  -> akun yang login (AkunResource, termasuk `can` untuk menu)
 *   referensi  -> nilai enum untuk isian pilihan (dikirim sekali, disimpan klien selama sesi)
 * Notifikasi toast memakai flash Inertia: Inertia::flash('toast', ['jenis' => ..., 'pesan' => ...]).
 */
class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => $request->user() instanceof User
                    ? (new AkunResource($request->user()))->resolve($request)
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shareOnce(Request $request): array
    {
        return [
            'referensi' => fn () => Referensi::data(),
        ];
    }
}
