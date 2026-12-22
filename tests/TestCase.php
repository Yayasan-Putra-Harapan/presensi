<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak boleh memanggil Master Data (atau layanan lain) sungguhan; semua lewat Http::fake().
        Http::preventStrayRequests();

        // Halaman Inertia (termasuk halaman galat) dirender tanpa aset hasil build.
        $this->withoutVite();
    }

    /** Autentikasi sebagai pengguna untuk request API berikutnya (token Sanctum tiruan). */
    protected function masukSebagai(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}
