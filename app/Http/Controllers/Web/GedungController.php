<?php

namespace App\Http\Controllers\Web;

use App\Http\Resources\GedungResource;
use App\Models\Gedung;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Master → Gedung: cermin bangunan Master Data, baca-saja + peta pratinjau (PLAN 1.3, M7). */
class GedungController extends WebController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Master/Gedung/Index', [
            'gedung' => fn () => GedungResource::collection(
                Gedung::query()->with('unit:id,kode,nama')->withCount('sesiPresensi')->orderByDesc('is_active')->orderBy('unit_id')->orderBy('nama')->get(),
            )->resolve($request),
            'peta' => config('presensi.peta'),
            'mdmUrl' => config('master_data.web_url'),
        ]);
    }
}
