<?php

use Illuminate\Support\Facades\Schedule;

/*
| Butuh scheduler berjalan:
|   produksi : cron `* * * * * php artisan schedule:run`
|   lokal    : php artisan schedule:work
*/

// Sinkronisasi unit, gedung, dan pegawai dari Master Data (PLAN 4.2), bawaan pukul 01.00.
Schedule::command('master:sinkron --pemicu=jadwal')
    ->cron((string) config('master_data.jadwal'))
    ->withoutOverlapping()
    ->runInBackground();

// Deteksi anomali minggu lalu (fake GPS lewat ml-service + titip absen), Senin 00.01 (PLAN SiBoard 4.6).
Schedule::command('presensi:deteksi-mingguan --pemicu=jadwal')
    ->weeklyOn(1, '00:01')
    ->timezone((string) config('app.timezone'))
    ->withoutOverlapping();
