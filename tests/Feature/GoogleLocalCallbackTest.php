<?php

namespace Tests\Feature;

use App\Support\LocalGoogleCallback;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class GoogleLocalCallbackTest extends TestCase
{
    private const PUBLIC_URL = 'https://tunnel.example.test';
    private const LOCAL_CALLBACK = 'http://127.0.0.1:8000/auth/google/callback';

    public function test_callback_memakai_hanya_dua_asal_yang_dikonfigurasi(): void
    {
        $resolve = fn (string $url, string $public = self::PUBLIC_URL, string $local = self::LOCAL_CALLBACK) =>
            LocalGoogleCallback::resolve(Request::create($url), $public, $local);

        $this->assertSame(self::PUBLIC_URL.'/auth/google/callback', $resolve(self::PUBLIC_URL.'/auth/google/redirect'));
        // Tunnel mungkin meneruskan HTTP tanpa X-Forwarded-Proto; hasil tetap
        // HTTPS dari konfigurasi, bukan dari input host bebas.
        $this->assertSame(self::PUBLIC_URL.'/auth/google/callback', $resolve('http://tunnel.example.test/auth/google/redirect'));
        $this->assertSame(self::LOCAL_CALLBACK, $resolve('http://127.0.0.1:8000/auth/google/redirect'));
        $this->assertNull($resolve('http://127.0.0.1:9000/auth/google/redirect'));
        $this->assertNull($resolve('https://lain.example.test/auth/google/redirect'));
        $this->assertNull($resolve(self::PUBLIC_URL, 'http://tunnel.example.test'));
        $this->assertNull($resolve(self::PUBLIC_URL, 'https://user:pass@tunnel.example.test'));
        $this->assertNull($resolve(self::PUBLIC_URL, self::PUBLIC_URL.'/path'));
        $this->assertNull($resolve(self::PUBLIC_URL, self::PUBLIC_URL, 'http://lain.example.test/auth/google/callback'));
        $this->assertNull($resolve(self::PUBLIC_URL, self::PUBLIC_URL, 'http://127.0.0.1:8000/auth/google/callback?x=y'));
    }

    public function test_redirect_google_memakai_callback_tepat_dan_menyimpan_state_pada_kedua_asal(): void
    {
        $this->configureDualOrigin();
        foreach ([
            self::PUBLIC_URL => self::PUBLIC_URL.'/auth/google/callback',
            'http://127.0.0.1:8000' => self::LOCAL_CALLBACK,
        ] as $origin => $callback) {
            Socialite::forgetDrivers();
            $response = $this->get($origin.'/auth/google/redirect')->assertRedirect();
            $location = $response->headers->get('Location');
            $this->assertSame('accounts.google.com', parse_url($location, PHP_URL_HOST));
            parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
            $this->assertSame($callback, $params['redirect_uri'] ?? null);
            $this->assertNotEmpty($params['state'] ?? null);
            $response->assertSessionHas('google_local_callback', $callback);
            $response->assertSessionHas('state', $params['state']);
        }
    }

    public function test_host_tidak_terdaftar_ditolak_dan_callback_beda_asal_tidak_melewati_state(): void
    {
        $this->configureDualOrigin();
        $this->get('https://lain.example.test/auth/google/redirect')->assertNotFound();
        $this->withSession(['google_local_callback' => self::LOCAL_CALLBACK, 'state' => 'sesi-asli'])
            ->get(self::PUBLIC_URL.'/auth/google/callback?state=sesi-asli&code=fiktif')
            ->assertRedirect()->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->withSession(['google_local_callback' => self::PUBLIC_URL.'/auth/google/callback', 'state' => 'sesi-asli'])
            ->get(self::PUBLIC_URL.'/auth/google/callback?state=salah&code=fiktif')
            ->assertRedirect()->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_mode_produksi_tidak_menggunakan_callback_lokal_walau_flag_diaktifkan(): void
    {
        $this->configureDualOrigin();
        $this->app['env'] = 'production';
        config(['services.google.redirect' => 'https://production.example.test/auth/google/callback']);
        Socialite::forgetDrivers();
        $response = $this->get('https://lain.example.test/auth/google/redirect')->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
        $this->assertSame('https://production.example.test/auth/google/callback', $params['redirect_uri'] ?? null);
        $response->assertSessionMissing('google_local_callback');
    }

    private function configureDualOrigin(): void
    {
        $this->app['env'] = 'testing';
        config([
            'app.url' => self::PUBLIC_URL,
            'services.google.client_id' => 'test-client',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => self::LOCAL_CALLBACK,
            'services.google.local_dual_origin' => true,
            'services.google.local_loopback_callback' => self::LOCAL_CALLBACK,
        ]);
    }
}
