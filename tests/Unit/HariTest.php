<?php

namespace Tests\Unit;

use App\Support\Hari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HariTest extends TestCase
{
    /**
     * @return array<string, array{list<mixed>, string}>
     */
    public static function label(): array
    {
        return [
            'kosong' => [[], '-'],
            'setiap hari' => [[7, 6, 5, 4, 3, 2, 1], 'Setiap hari'],
            'senin–sabtu' => [[1, 2, 3, 4, 5, 6], 'Senin–Sabtu'],
            'senin–jumat (urutan acak, duplikat)' => [[5, 1, 3, 2, 4, 4], 'Senin–Jumat'],
            'akhir pekan' => [[6, 7], 'Sab, Min'],
            'satu hari' => [[5], 'Jumat'],
            'berselang' => [[1, 3, 5], 'Sen, Rab, Jum'],
            'nilai di luar 1..7 dibuang' => [[0, 2, '3', 9], 'Sel, Rab'],
        ];
    }

    /**
     * @param  list<mixed>  $hari
     */
    #[DataProvider('label')]
    public function test_label_hari(array $hari, string $harapan): void
    {
        $this->assertSame($harapan, Hari::label($hari));
    }
}
