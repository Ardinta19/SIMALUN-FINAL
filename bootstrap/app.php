<?php

use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\ResetAdminQueues;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\SanitizeInput;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',

    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // Kueri antrean boleh dimemo selama satu permintaan, bukan antar
        // permintaan dalam proses yang sama (tes/worker yang hidup lama).
        $middleware->web(prepend: [ResetAdminQueues::class]);

        // Kata sandi boleh mengandung spasi di awal atau akhir; nilainya tidak
        // boleh diubah sebelum diperiksa saat pengguna mengganti email.
        $middleware->trimStrings(except: ['profile_email_password']);

        // Apply input sanitization to all web requests
        $middleware->web(append: [
            SanitizeInput::class,
            SecurityHeaders::class,
            EnsureActiveAccount::class,
        ]);

        // CATATAN: proxy tepercaya TIDAK diatur di sini. Closure ini dijalankan
        // saat kernel diselesaikan, yaitu SEBELUM bootstrapper LoadConfiguration,
        // sehingga `config()` belum tersedia — memanggilnya menghasilkan
        // "Target class [config] does not exist" pada setiap perintah artisan.
        // Pengaturannya ada di AppServiceProvider::boot(), setara dengan
        // `$middleware->trustProxies(at: ...)`.
    })
        //
    ->withExceptions(function (Exceptions $exceptions): void {
        // Jangan menyimpan kata sandi konfirmasi atau token reset di old input,
        // bahkan bila validasi kolom lain gagal lebih dahulu.
        $exceptions->dontFlash(['profile_email_password', 'token']);
    })->create();
