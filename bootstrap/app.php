<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'role.scope' => \App\Http\Middleware\RoleMiddleware::class,
            'admin.access' => \App\Http\Middleware\EnsureNotKaryawan::class,
            'karyawan.access' => \App\Http\Middleware\EnsureKaryawan::class,
            'must.password' => \App\Http\Middleware\MustChangePassword::class,
        ]);

        /* ---- Wajib ganti password setelah reset oleh admin ----
           Ditambahkan ke grup `web` (setelah StartSession) agar semua
           halaman — admin, portal karyawan, dan publik yang butuh auth —
           dijaga: akun dengan penanda must_change_password diarahkan
           ke halaman ganti password sebelum boleh lanjut. */
        $middleware->web(append: [
            // Normalisasi trim/spasi input teks (bukan password) sebelum validasi.
            \App\Http\Middleware\NormalizeTextInput::class,
            // Akun nonaktif diputus lebih dulu; baru setelah itu aturan
            // wajib-ganti-password berlaku.
            \App\Http\Middleware\EnsureAccountActive::class,
            \App\Http\Middleware\MustChangePassword::class,
        ]);

        /* ---- Cookie preferensi tema (`pln_theme`) ditulis oleh JavaScript
           (public/js/theme.js), bukan Laravel — jangan didekripsi. Tanpa
           pengecualian ini, cookie terbaca null dan server selalu merender
           tema default sebelum skrip berjalan. */
        $middleware->encryptCookies(except: ['pln_theme']);

        /* ---- Trust semua proxy (ngrok / cloudflare tunnel / LB) ----
           Tanpa ini, akses lewat ngrok membuat Laravel menganggap
           request "http" (padahal browser di https): cookie session
           & CSRF tidak ter-set flag Secure, token tidak cocok, dan
           submit form login berujung "419 Page Expired".
           Dengan trustProxies, header X-Forwarded-Proto/Host dipakai
           sehingga URL, cookie, dan redirect tetap https. */
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Catat setiap penolakan otorisasi (403) ke aktivitas keamanan.
        $logForbidden = static function (\Illuminate\Http\Request $request, string $reason = ''): void {
            try {
                \App\Services\ActivityLogger::log('access_denied', auth()->user(), [
                    'module'      => 'keamanan',
                    'description' => 'Akses ditolak (403) pada ' . $request->method() . ' /' . ltrim($request->path(), '/')
                        . ($reason !== '' ? ' — ' . \Illuminate\Support\Str::limit($reason, 200) : ''),
                    'method' => $request->method(),
                    'path'   => ltrim($request->path(), '/'),
                ]);
            } catch (\Throwable) {
                // Logging tidak boleh mengganggu render halaman 403.
            }
        };

        $exceptions->render(function (\Illuminate\Auth\Access\AuthorizationException $e, \Illuminate\Http\Request $request) use ($logForbidden) {
            $logForbidden($request, $e->getMessage());

            return null;
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) use ($logForbidden) {
            if ($e->getStatusCode() === 403) {
                $logForbidden($request, $e->getMessage());
            }

            return null;
        });
    })->create();
