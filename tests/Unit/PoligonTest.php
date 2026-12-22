<?php

namespace Tests\Unit;

use App\Support\Poligon;
use PHPUnit\Framework\TestCase;

class PoligonTest extends TestCase
{
    public function test_titik_penutup_dibuang_dan_nilai_menjadi_float(): void
    {
        $hasil = Poligon::normalisasi([[0, 0], ['0', '1'], [1, 1], [0, 0]]);

        $this->assertSame([[0.0, 0.0], [0.0, 1.0], [1.0, 1.0]], $hasil);
    }

    public function test_persegi_dan_poligon_cekung_tidak_berpotongan_sendiri(): void
    {
        $this->assertFalse(Poligon::berpotonganSendiri([[0, 0], [0, 2], [2, 2], [2, 0]]));
        // Bentuk L (cekung) tetap valid.
        $this->assertFalse(Poligon::berpotonganSendiri([[0, 0], [0, 2], [1, 2], [1, 1], [2, 1], [2, 0]]));
    }

    public function test_bentuk_terpelintir_terdeteksi(): void
    {
        // Urutan titik "dasi kupu-kupu": sisi (0,0)-(1,1) memotong sisi (1,0)-(0,1).
        $this->assertTrue(Poligon::berpotonganSendiri([[0, 0], [1, 1], [1, 0], [0, 1]]));
    }
}
