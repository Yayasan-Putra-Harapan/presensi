<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\User;
use App\Services\MasterData\PemetaanPegawai;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Pengguna di Master → Pengguna. */
class PenggunaResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly User $pengguna)
    {
        parent::__construct($pengguna);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $u = $this->pengguna;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'nomor_induk' => $u->nomor_induk,
            'role' => $u->role?->value,
            'role_label' => $u->role?->label(),
            'kategori' => $u->kategori?->value,
            'kategori_label' => $u->kategori?->label(),
            'unit' => $u->unit === null ? null : ['id' => $u->unit->id, 'kode' => $u->unit->kode, 'nama' => $u->unit->nama],
            'peran_master' => $u->peran_master ?? [],
            'peran_master_label' => array_map(fn (string $p) => PemetaanPegawai::labelPeran($p), $u->peran_master ?? []),
            'kepala_unit' => $u->kepalaUnit(),
            'pimpinan' => $u->pimpinan(),
            'status_kepegawaian' => $u->status_kepegawaian,
            'tanggal_masuk' => $this->tanggal($u->tanggal_masuk),
            'wajib_presensi' => $u->wajib_presensi,
            'is_active' => $u->is_active,
            // master = pegawai Master Data, lokal = akun admin IT.
            'sumber' => $u->dariMaster() ? 'master' : 'lokal',
            'master_karyawan_id' => $u->master_karyawan_id,
            'status_master' => $u->status_master?->value,
            'status_master_label' => $u->status_master?->label(),
            'synced_at' => $this->waktu($u->synced_at),
            'terkunci' => $u->kolomTerkunci(),
        ];
    }
}
