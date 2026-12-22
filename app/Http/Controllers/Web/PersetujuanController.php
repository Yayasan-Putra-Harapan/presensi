<?php

namespace App\Http\Controllers\Web;

use App\Services\Kepegawaian\LayananPersetujuan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kotak Persetujuan: izin, cuti, dinas luar, dan pengajuan koreksi yang menunggu (PLAN 5.5). */
class PersetujuanController extends WebController
{
    public function index(Request $request, LayananPersetujuan $persetujuan): Response
    {
        return Inertia::render('Kepegawaian/Persetujuan', [
            'kotak' => fn () => $persetujuan->kotak($this->pengguna($request)),
        ]);
    }
}
