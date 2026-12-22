<?php

namespace App\Http\Resources;

use App\Enums\Peran;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Akun yang sedang login, termasuk peran & hak akses (`can`) agar klien bisa menyesuaikan menu.
 * Cakupan data tetap diperiksa server (CakupanPetugas); `can` hanya untuk menyembunyikan menu.
 */
class AkunResource extends JsonResource
{
    public function __construct(private readonly User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $u = $this->user;
        $peran = app(CakupanPetugas::class)->peran($u);

        return [
            'id' => $u->id,
            'name' => $u->name,
            // Email hanya untuk akun lokal; detail pegawai: lihat ProfilMasterPegawai.
            'email' => $u->email,
            'role' => $u->role?->value,
            'role_label' => $u->role?->label(),
            'peran' => array_map(fn (Peran $p) => $p->value, $peran),
            'peran_label' => array_map(fn (Peran $p) => $p->label(), $peran),
            'kategori' => $u->kategori?->value,
            'kategori_label' => $u->kategori?->label(),
            'nomor_induk' => $u->nomor_induk,
            'unit' => $u->unit === null ? null : ['id' => $u->unit->id, 'kode' => $u->unit->kode, 'nama' => $u->unit->nama],
            // master = pegawai Master Data (identitas & kata sandi dikelola di sana), lokal = akun admin.
            'sumber' => $u->dariMaster() ? 'master' : 'lokal',
            'terkunci' => $u->kolomTerkunci(),
            'can' => [
                'presensi' => $u->can('presensi-mandiri'),
                'pantau' => $u->can('pantau'),
                'persetujuan' => $u->can('persetujuan'),
                'koreksiLangsung' => $u->can('koreksi-langsung'),
                'kelolaPengaturan' => $u->can('kelola-pengaturan'),
                'lihatJamKerja' => $u->can('lihat-jam-kerja'),
                'lihatPenyetuju' => $u->can('lihat-penyetuju'),
                'deteksi' => $u->can('deteksi-anomali'),
                'lihatGedung' => $u->can('lihat-gedung'),
                'lihatPengguna' => $u->can('lihat-pengguna'),
                'kelolaPengguna' => $u->can('kelola-pengguna'),
            ],
        ];
    }
}
