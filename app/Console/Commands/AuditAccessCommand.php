<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Periksa peta pembatasan rute tanpa membuka browser.
 *
 * Dipakai saat ada laporan "pelanggan bisa masuk area admin": jalankan
 * `php artisan access:audit`, lalu lihat apakah ada rute admin yang lupa
 * dibungkus `role:admin`. Perintah ini juga bisa dipakai sebagai pemeriksaan
 * cepat setelah menambah rute baru.
 */
class AuditAccessCommand extends Command
{
    protected $signature = 'access:audit';

    protected $description = 'Periksa pembatasan peran admin dan pelanggan pada seluruh rute';

    /** @var array<string, int> */
    private array $hitung = ['admin' => 0, 'customer' => 0, 'publik' => 0];

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $masalah = [];

    public function handle(): int
    {
        foreach (Route::getRoutes() as $rute) {
            $nama = $rute->getName() ?? '<tanpa nama>';
            $jalur = '/'.ltrim($rute->uri(), '/');

            $peran = null;
            $punyaAuth = false;

            foreach ($rute->gatherMiddleware() as $middleware) {
                if (! is_string($middleware)) {
                    continue;
                }

                if (str_starts_with($middleware, 'role:')) {
                    $peran = substr($middleware, strlen('role:'));
                }

                if ($middleware === 'auth' || str_starts_with($middleware, 'auth:')) {
                    $punyaAuth = true;
                }
            }

            $daftarPeran = $peran === null
                ? []
                : array_values(array_filter(array_map('trim', explode(',', $peran))));

            $area = $this->area($nama, $jalur, $daftarPeran);
            $this->hitung[$area]++;

            if ($area === 'admin' && ! in_array('admin', $daftarPeran, true)) {
                $this->masalah[] = [$nama, $jalur, 'Rute area admin tanpa role:admin'];
            }

            if ($area === 'customer' && ! in_array('customer', $daftarPeran, true)) {
                $this->masalah[] = [$nama, $jalur, 'Rute area pelanggan tanpa role:customer'];
            }

            if ($area !== 'publik' && ! $punyaAuth) {
                $this->masalah[] = [$nama, $jalur, 'Rute peran tanpa middleware auth'];
            }

            $asing = array_diff($daftarPeran, ['admin', 'customer']);

            if ($asing !== []) {
                $this->masalah[] = [$nama, $jalur, 'Peran tidak dikenal: '.implode(',', $asing)];
            }
        }

        $this->line(sprintf(
            'Rute terbaca: %d — admin %d, pelanggan %d, publik %d.',
            array_sum($this->hitung),
            $this->hitung['admin'],
            $this->hitung['customer'],
            $this->hitung['publik'],
        ));

        if ($this->masalah === []) {
            $this->info('Aman: setiap rute admin memakai role:admin, rute pelanggan memakai role:customer, dan keduanya memakai auth.');

            return self::SUCCESS;
        }

        $this->error('Ditemukan '.count($this->masalah).' rute tanpa pembatasan yang benar:');
        $this->table(['Rute', 'Jalur', 'Masalah'], $this->masalah);

        return self::FAILURE;
    }

    /**
     * @param  array<int, string>  $peran
     */
    private function area(string $nama, string $jalur, array $peran): string
    {
        if (in_array('admin', $peran, true)) {
            return 'admin';
        }

        if (in_array('customer', $peran, true)) {
            return 'customer';
        }

        $polos = ltrim($jalur, '/');

        if (str_starts_with($nama, 'admin.') || str_starts_with($polos, 'admin/')) {
            return 'admin';
        }

        if (str_starts_with($nama, 'customer.') || str_starts_with($polos, 'customer/')) {
            return 'customer';
        }

        return 'publik';
    }
}
