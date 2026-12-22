<?php

namespace App\Services\MasterData;

use RuntimeException;

class SinkronisasiSedangBerjalan extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Sinkronisasi Master Data sedang berjalan. Tunggu sampai selesai.');
    }
}
