<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aksi yang tidak boleh dilakukan karena aturan bisnis (409) atau hak akses data (403).
 * Dilempar dari Service sehingga dipakai sama oleh API dan Web:
 *   API (api/*)        -> JSON {"message"} dengan status 409/403
 *   Inertia, GET       -> halaman Galat
 *   Inertia, aksi tulis -> kembali ke halaman sebelumnya + toast error
 */
class AksiDitolak extends RuntimeException
{
    public function __construct(string $pesan, private readonly int $status = 409)
    {
        parent::__construct($pesan);
    }

    public static function terlarang(string $pesan = 'Anda tidak memiliki akses ke data ini.'): self
    {
        return new self($pesan, 403);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function render(Request $request): Response
    {
        if ($request->is('api/*') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'))) {
            return response()->json(['message' => $this->getMessage()], $this->status);
        }

        if ($request->isMethod('GET')) {
            return Inertia::render('Galat', ['status' => $this->status, 'pesan' => $this->getMessage()])
                ->toResponse($request)
                ->setStatusCode($this->status);
        }

        Inertia::flash('toast', ['jenis' => 'error', 'pesan' => $this->getMessage()]);

        return back(fallback: route('dasbor'));
    }
}
