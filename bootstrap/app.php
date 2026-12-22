<?php

use App\Exceptions\AksiDitolak;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\TokenIntegrasi;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'aktif' => EnsureUserIsActive::class,
            'integrasi' => TokenIntegrasi::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dasbor'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Penolakan aturan bisnis (di luar area, pengajuan beririsan, ...) adalah jawaban untuk pengguna,
        // bukan galat sistem: jangan masuk log galat agar galat sungguhan tidak tenggelam.
        $exceptions->dontReport(AksiDitolak::class);

        // REST API (/api/*) selalu JSON: 422 validasi, 401, 403, 404, 409, ...
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia')),
        );

        // Antarmuka web (Inertia): halaman galat yang rapi, atau toast bila terjadi saat menyimpan.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            $json = $request->is('api/*') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'));
            if ($json || $e instanceof AksiDitolak || $status < 400 || $status === 422) {
                return $response;
            }

            if ($status === 419) {
                Inertia::flash('toast', ['jenis' => 'error', 'pesan' => 'Sesi Anda kedaluwarsa. Muat ulang halaman lalu coba lagi.']);

                return back(fallback: route('dasbor'));
            }

            // Saat development, galat server tetap memakai halaman detail Laravel.
            if ($status >= 500 && $status !== 503 && config('app.debug')) {
                return $response;
            }

            $pesan = $e instanceof HttpExceptionInterface && $e->getMessage() !== '' ? $e->getMessage() : null;

            if (! $request->isMethod('GET') && $status !== 404) {
                Inertia::flash('toast', ['jenis' => 'error', 'pesan' => $pesan ?? 'Terjadi kesalahan. Coba lagi.']);

                return back(fallback: route('dasbor'));
            }

            return Inertia::render('Galat', ['status' => $status, 'pesan' => $pesan])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
