<?php

namespace App\Models;

use App\Enums\StatusSinkronisasi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kali sinkronisasi Master Data (manual, terjadwal, atau dari artisan).
 *
 * @property int $id
 * @property StatusSinkronisasi $status
 * @property string $sumber http / fake
 * @property string $pemicu manual, jadwal, perintah, seeder
 * @property int|null $dipicu_oleh
 * @property list<string> $bagian
 * @property array<string, array{jumlah: array<string, int>, konflik: list<string>}>|null $ringkasan
 * @property string|null $pesan
 * @property CarbonImmutable $mulai_at
 * @property CarbonImmutable|null $selesai_at
 * @property-read User|null $pemicuPengguna
 */
#[Table('sinkronisasi_master')]
#[Fillable(['status', 'sumber', 'pemicu', 'dipicu_oleh', 'bagian', 'ringkasan', 'pesan', 'mulai_at', 'selesai_at'])]
class RiwayatSinkronisasi extends Model
{
    protected function casts(): array
    {
        return [
            'status' => StatusSinkronisasi::class,
            'bagian' => 'array',
            'ringkasan' => 'array',
            'mulai_at' => 'datetime',
            'selesai_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pemicuPengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dipicu_oleh');
    }

    public function durasiDetik(): ?int
    {
        return $this->selesai_at === null ? null : (int) $this->mulai_at->diffInSeconds($this->selesai_at);
    }
}
