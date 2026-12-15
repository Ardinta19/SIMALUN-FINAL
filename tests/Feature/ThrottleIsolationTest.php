<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Uji middleware throttle yang benar-benar dipasang pada rute aplikasi,
 * dengan endpoint tiruan dan cache array: tidak mengakses model/database.
 */
class ThrottleIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array', 'session.driver' => 'array']);
        Cache::store('array')->flush();
    }

    private function throttleFor(string $name): string
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, 'Rute tidak ditemukan: '.$name);
        $found = array_values(array_filter($route->gatherMiddleware(), fn ($value) => str_starts_with($value, 'throttle:')));
        $this->assertCount(1, $found, 'Throttle tidak ditemukan/duplikat pada '.$name);

        return $found[0];
    }

    private function fixture(string $uri, string $middleware): void
    {
        Route::get($uri, fn () => response('ok'))->middleware($middleware);
    }

    public function test_aktivitas_tamu_pada_saran_tidak_menghabiskan_kuota_masuk_atau_daftar(): void
    {
        $this->fixture('/_tes-throttle/cari', $this->throttleFor('search.suggest'));
        $this->fixture('/_tes-throttle/masuk', $this->throttleFor('login.post'));
        $this->fixture('/_tes-throttle/daftar', $this->throttleFor('register.post'));

        for ($i = 0; $i < 8; $i++) $this->get('/_tes-throttle/cari')->assertOk();
        for ($i = 0; $i < 5; $i++) $this->get('/_tes-throttle/masuk')->assertOk();
        $this->get('/_tes-throttle/masuk')->assertStatus(429);
        $this->get('/_tes-throttle/daftar')->assertOk();
        $this->get('/_tes-throttle/cari')->assertOk();
    }

    public function test_polling_akun_tidak_menghabiskan_kuota_checkout(): void
    {
        $this->be(new GenericUser(['id' => 3101]), 'web');
        $this->fixture('/_tes-throttle/notifikasi', $this->throttleFor('realtime.notifications'));
        $this->fixture('/_tes-throttle/checkout', $this->throttleFor('rental.checkout.store'));

        for ($i = 0; $i < 8; $i++) $this->get('/_tes-throttle/notifikasi')->assertOk();
        for ($i = 0; $i < 6; $i++) $this->get('/_tes-throttle/checkout')->assertOk();
        $this->get('/_tes-throttle/checkout')->assertStatus(429);
        $this->get('/_tes-throttle/notifikasi')->assertOk();
    }

    public function test_seluruh_tindakan_keranjang_berbagi_batas_dan_terpisah_dari_pencarian(): void
    {
        $this->fixture('/_tes-throttle/cart-tambah', $this->throttleFor('cart.duplicate'));
        $this->fixture('/_tes-throttle/cart-kurang', $this->throttleFor('cart.decrement'));
        $this->fixture('/_tes-throttle/cari', $this->throttleFor('search.suggest'));

        for ($i = 0; $i < 15; $i++) {
            $this->get('/_tes-throttle/cart-tambah')->assertOk();
            $this->get('/_tes-throttle/cart-kurang')->assertOk();
        }
        $this->get('/_tes-throttle/cart-tambah')->assertStatus(429);
        $this->get('/_tes-throttle/cari')->assertOk();
        $this->assertSame($this->throttleFor('cart.store'), $this->throttleFor('cart.clear'));
        $this->assertSame($this->throttleFor('cart.store'), $this->throttleFor('cart.destroy'));
    }

    public function test_pemeriksaan_kata_sandi_berbagi_batas_per_akun(): void
    {
        $route = Route::getRoutes()->getByAction(\App\Http\Controllers\Auth\ConfirmablePasswordController::class.'@store');
        $this->assertNotNull($route);
        $confirm = array_values(array_filter($route->gatherMiddleware(), fn ($value) => str_starts_with($value, 'throttle:')));
        $this->assertCount(1, $confirm);
        $this->assertSame($confirm[0], $this->throttleFor('password.update'));
        $this->assertSame($confirm[0], $this->throttleFor('profile.destroy'));

        $this->fixture('/_tes-throttle/konfirmasi', $confirm[0]);
        $this->fixture('/_tes-throttle/ubah-sandi', $this->throttleFor('password.update'));
        $this->fixture('/_tes-throttle/hapus-akun', $this->throttleFor('profile.destroy'));
        $this->be(new GenericUser(['id' => 3201]), 'web');
        for ($i = 0; $i < 3; $i++) $this->get('/_tes-throttle/konfirmasi')->assertOk();
        for ($i = 0; $i < 2; $i++) $this->get('/_tes-throttle/ubah-sandi')->assertOk();
        $this->get('/_tes-throttle/hapus-akun')->assertStatus(429);
        $this->be(new GenericUser(['id' => 3202]), 'web');
        $this->get('/_tes-throttle/hapus-akun')->assertOk();
    }
}
