<?php

namespace App\Services\MasterData;

use RuntimeException;

/** Master Data menjawab 401/422 pada /auth/login: email/username atau kata sandi salah. */
class KredensialDitolak extends RuntimeException {}
