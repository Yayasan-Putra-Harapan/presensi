<?php

namespace App\Support;

/**
 * Hasil aksi dari Service: pesan untuk pengguna + data yang berubah.
 * Controller API mengirimnya sebagai {"message", "data"}, controller Web sebagai toast + redirect.
 *
 * @template TData
 */
final readonly class Hasil
{
    /**
     * @param  TData  $data
     */
    public function __construct(
        public string $pesan,
        public mixed $data = null,
    ) {}
}
