<?php

namespace App\Services\MasterData;

use App\Enums\StatusSinkronisasi;
use App\Http\Resources\RiwayatSinkronisasiResource;
use App\Models\Gedung;
use App\Models\RiwayatSinkronisasi;
use App\Models\Unit;
use App\Models\User;

/** Status koneksi & riwayat sinkronisasi Master Data untuk admin. */
final class InfoSinkronisasi
{
    public function __construct(
        private readonly Sinkronisasi $sinkronisasi,
        private readonly PenjagaSumber $penjaga,
    ) {}

    /**
     * @return array{data: array<mixed>, meta: array<string, mixed>}
     */
    public function ringkas(int $jumlahRiwayat = 20): array
    {
        $riwayat = RiwayatSinkronisasi::query()
            ->with('pemicuPengguna:id,name')
            ->orderByDesc('mulai_at')
            ->orderByDesc('id')
            ->limit($jumlahRiwayat)
            ->get();

        $terakhirSukses = RiwayatSinkronisasi::query()
            ->where('status', StatusSinkronisasi::Sukses)
            ->latest('selesai_at')
            ->first()
            ?->selesai_at;

        return [
            'data' => RiwayatSinkronisasiResource::collection($riwayat)->resolve(),
            'meta' => [
                'sumber' => config('master_data.driver') === 'fake' ? 'fake' : 'http',
                // Hanya host, tanpa token.
                'server' => parse_url((string) config('master_data.url'), PHP_URL_HOST) ?: null,
                'token_terpasang' => filled(config('master_data.token')),
                'bentrok' => $this->penjaga->bentrok(),
                'jadwal' => config('master_data.jadwal'),
                'berjalan' => $this->sinkronisasi->sedangBerjalan(),
                'terakhir_sukses_at' => $terakhirSukses?->toIso8601String(),
                'jumlah' => [
                    'unit' => Unit::query()->where('is_active', true)->count(),
                    'gedung' => Gedung::query()->where('is_active', true)->count(),
                    'gedung_tanpa_area' => Gedung::query()->where('is_active', true)->whereNull('poligon')->count(),
                    'pegawai' => User::query()->pegawai()->where('is_active', true)->count(),
                    'pegawai_nonaktif' => User::query()->pegawai()->where('is_active', false)->count(),
                    'akun_lokal' => User::query()->whereNull('master_karyawan_id')->count(),
                ],
            ],
        ];
    }
}
