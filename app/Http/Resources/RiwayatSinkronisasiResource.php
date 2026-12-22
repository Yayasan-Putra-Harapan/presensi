<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\RiwayatSinkronisasi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RiwayatSinkronisasiResource extends JsonResource
{
    use FormatWaktu;

    private const LABEL_PEMICU = [
        'manual' => 'Tombol sinkronkan',
        'jadwal' => 'Terjadwal',
        'perintah' => 'Perintah artisan',
        'seeder' => 'Data demo',
    ];

    public function __construct(private readonly RiwayatSinkronisasi $riwayat)
    {
        parent::__construct($riwayat);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $r = $this->riwayat;

        return [
            'id' => $r->id,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'sumber' => $r->sumber,
            'pemicu' => $r->pemicu,
            'pemicu_label' => self::LABEL_PEMICU[$r->pemicu] ?? $r->pemicu,
            'dipicu_oleh' => $this->whenLoaded('pemicuPengguna', fn () => $r->pemicuPengguna === null
                ? null
                : ['id' => $r->pemicuPengguna->id, 'name' => $r->pemicuPengguna->name]),
            'bagian' => $r->bagian,
            // {"pengguna": {"jumlah": {"dibuat": 3, ...}, "konflik": ["..."]}, "gedung": {...}}
            'ringkasan' => $r->ringkasan,
            'pesan' => $r->pesan,
            'mulai_at' => $this->waktu($r->mulai_at),
            'selesai_at' => $this->waktu($r->selesai_at),
            'durasi_detik' => $r->durasiDetik(),
        ];
    }
}
