<?php

namespace App\Services\MasterData;

/**
 * Penghitung hasil sinkronisasi satu bagian (pengguna / gedung), disimpan di riwayat.
 */
final class RingkasanSinkron
{
    /** Batas jumlah pesan konflik yang disimpan per bagian. */
    private const MAKS_KONFLIK = 50;

    /** @var array<string, int> */
    private array $jumlah = [];

    /** @var list<string> */
    private array $konflik = [];

    public function tambah(string $kunci, int $nilai = 1): void
    {
        $this->jumlah[$kunci] = ($this->jumlah[$kunci] ?? 0) + $nilai;
    }

    public function jumlah(string $kunci): int
    {
        return $this->jumlah[$kunci] ?? 0;
    }

    public function konflik(string $pesan): void
    {
        $this->tambah('konflik');

        if (count($this->konflik) < self::MAKS_KONFLIK) {
            $this->konflik[] = $pesan;
        }
    }

    /** @return array{jumlah: array<string, int>, konflik: list<string>} */
    public function toArray(): array
    {
        return ['jumlah' => $this->jumlah, 'konflik' => $this->konflik];
    }
}
