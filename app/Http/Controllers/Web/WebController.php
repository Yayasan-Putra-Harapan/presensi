<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Hasil;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Dasar controller antarmuka web (Inertia + React, sesi login). Halaman menerima data lewat props;
 * aksi tulis diakhiri toast + redirect. Logika sama dengan REST API: app/Services.
 */
abstract class WebController extends Controller
{
    /**
     * Toast sukses lalu kembali ke halaman sebelumnya (atau ke `$ke`).
     *
     * @param  Hasil<mixed>|string  $hasil
     */
    protected function berhasil(Hasil|string $hasil, ?string $ke = null): RedirectResponse
    {
        Inertia::flash('toast', ['jenis' => 'success', 'pesan' => $hasil instanceof Hasil ? $hasil->pesan : $hasil]);

        return $ke !== null ? redirect()->to($ke) : back(fallback: route('dasbor'));
    }

    protected function gagal(string $pesan): RedirectResponse
    {
        Inertia::flash('toast', ['jenis' => 'error', 'pesan' => $pesan]);

        return back(fallback: route('dasbor'));
    }
}
