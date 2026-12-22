<?php

namespace App\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Kolom yang dikelola Master Data (identitas akun, kode/nama gedung) tidak boleh diubah di aplikasi ini.
 * Klien boleh tetap mengirim kolom tersebut selama nilainya sama dengan yang tersimpan (formulir lengkap).
 */
final class KolomMaster
{
    private const LABEL = [
        'name' => 'Nama', 'nama' => 'Nama', 'email' => 'Email',
        'nomor_induk' => 'Nomor induk', 'jenis_kelamin' => 'Jenis kelamin', 'no_hp' => 'Nomor HP',
        'is_active' => 'Status aktif', 'password' => 'Kata sandi', 'kode' => 'Kode',
    ];

    /**
     * Pesan galat per kolom yang nilainya diubah.
     *
     * @param  array<string, mixed>  $input  data request
     * @param  list<string>  $kolom  kolom terkunci
     * @return array<string, string>
     */
    public static function perubahan(array $input, Model $model, array $kolom): array
    {
        $galat = [];

        foreach ($kolom as $k) {
            if (! array_key_exists($k, $input)) {
                continue;
            }

            // Kata sandi tidak pernah dibandingkan; mengisinya saja sudah berarti mengubah.
            $lama = $k === 'password' ? null : $model->getAttribute($k);

            if (! self::sama($input[$k], $lama)) {
                $galat[$k] = (self::LABEL[$k] ?? ucfirst($k)).' dikelola Master Data dan tidak bisa diubah di aplikasi ini.';
            }
        }

        return $galat;
    }

    private static function sama(mixed $baru, mixed $lama): bool
    {
        if ($lama instanceof BackedEnum) {
            $lama = $lama->value;
        }

        if (is_bool($lama)) {
            return filter_var($baru, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === $lama;
        }

        $normal = fn (mixed $v): ?string => is_scalar($v) && trim((string) $v) !== '' ? mb_strtolower(trim((string) $v)) : null;

        return $normal($baru) === $normal($lama);
    }
}
