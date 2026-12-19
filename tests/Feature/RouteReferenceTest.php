<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Nama rute dan nama view yang ditulis di Blade/controller harus benar-benar ada.
 *
 * Salah ketik satu huruf pada `route('admin.rental.orders')` atau
 * `@include('layouts.component._icon')` baru terasa saat halaman dibuka, dan
 * hasilnya 500 — bukan pesan yang bisa dimengerti pengguna. Pemeriksaan ini
 * mencocokkan pemanggilan literal dengan rute yang didaftarkan Laravel
 * (termasuk awalan grup yang sebenarnya) dan berkas di `resources/views`.
 */
class RouteReferenceTest extends TestCase
{
    /** @return array<int, string> */
    private function phpFiles(): array
    {
        $out = [];
        foreach (['app', 'resources/views', 'public/js'] as $dir) {
            $root = base_path($dir);
            if (! is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                if (preg_match('/\.(php|blade\.php|js)$/', $file->getFilename())) {
                    $out[] = str_replace('\\', '/', $file->getPathname());
                }
            }
        }
        sort($out);

        return $out;
    }

    /** Hanya helper global route('nama'), bukan metode $request->route('parameter'). */
    private function literalRouteNames(string $source): array
    {
        preg_match_all("/(?<![a-zA-Z0-9_>$:])route\\('([a-z][a-z0-9_.\\-]*)'/", $source, $matches);

        return $matches[1];
    }

    public function test_pemindaian_membedakan_helper_rute_dan_parameter_request(): void
    {
        $source = <<<'PHP'
route('dashboard');
$request->route('hash');
$request?->route('id');
Example::route('bukan-helper');
route('admin.rental.orders');
PHP;
        $this->assertSame(['dashboard', 'admin.rental.orders'], $this->literalRouteNames($source));
    }

    public function test_setiap_nama_rute_yang_dipanggil_benar_benar_ada(): void
    {
        // Gunakan nama rute sesungguhnya setelah awalan grup diterapkan.
        // Menggabungkan semua awalan dengan semua nama menghasilkan positif
        // palsu, misalnya realtime.admin-unit yang sebenarnya admin.realtime.admin-unit.
        $this->assertTrue(count(Route::getRoutes()) > 80, 'Daftar rute tidak terbaca dengan benar.');

        $masalah = [];
        $dipakai = 0;

        foreach ($this->phpFiles() as $path) {
            $source = (string) file_get_contents($path);
            foreach ($this->literalRouteNames($source) as $nama) {
                $dipakai++;
                if (! Route::has($nama)) {
                    $masalah[] = str_replace(base_path().'/', '', $path).' memanggil rute '.$nama;
                }
            }
        }

        $this->assertTrue($dipakai > 100, 'Pemanggilan route() tidak terbaca dengan benar.');
        $this->assertSame([], array_values(array_unique($masalah)), implode(' | ', array_values(array_unique($masalah))));
    }

    public function test_nama_realtime_mengikuti_grup_rute_admin(): void
    {
        $this->assertTrue(Route::has('realtime.notifications'));
        $this->assertTrue(Route::has('realtime.unit'));
        $this->assertTrue(Route::has('admin.realtime.admin-unit'));
        $this->assertFalse(Route::has('realtime.admin-unit'));
    }

    public function test_setiap_view_yang_dirujuk_benar_benar_ada(): void
    {
        $masalah = [];
        $dirujuk = 0;

        foreach ($this->phpFiles() as $path) {
            $source = (string) file_get_contents($path);

            preg_match_all("/@(?:include|extends|each)\\('([a-zA-Z0-9_.\\-]+)'/", $source, $blade, PREG_SET_ORDER);
            preg_match_all("/view\\('([a-zA-Z0-9_.\\-]+)'/", $source, $kontroler, PREG_SET_ORDER);

            foreach (array_merge($blade, $kontroler) as $item) {
                $nama = $item[1];
                if ($nama === '' || str_contains($nama, '$')) {
                    continue;
                }

                $dirujuk++;
                $file = resource_path('views/'.str_replace('.', '/', $nama).'.blade.php');
                if (! is_file($file)) {
                    $masalah[] = str_replace(base_path().'/', '', $path).' merujuk view '.$nama;
                }
            }
        }

        $this->assertTrue($dirujuk > 100, 'Rujukan view tidak terbaca dengan benar.');
        $this->assertSame([], array_values(array_unique($masalah)), implode(' | ', array_values(array_unique($masalah))));
    }

    /**
     * Nama rute ganda membuat `route('nama')` diam-diam menunjuk ke rute yang
     * terakhir didaftarkan. Selama alamatnya kebetulan sama, tidak ada gejala;
     * begitu salah satunya pindah alamat, tautan di seluruh aplikasi berubah
     * tanpa satu pun tes gagal.
     */
    public function test_tidak_ada_nama_rute_yang_ganda(): void
    {
        $ganda = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($rute) => $rute->getName())
            ->filter()
            ->countBy()
            ->filter(fn ($jumlah) => $jumlah > 1)
            ->keys()
            ->values()
            ->all();

        $this->assertSame([], $ganda, 'Nama rute ganda: '.implode(', ', $ganda));
    }
}
