<?php

namespace App\Services\MasterData;

use RuntimeException;

/** Master Data menjawab 403 pada /auth/login: kredensial benar, tetapi akun berstatus non-aktif. */
class AkunNonaktif extends RuntimeException {}
