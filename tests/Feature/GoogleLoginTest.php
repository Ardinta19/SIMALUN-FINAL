<?php

namespace Tests\Feature;

use App\Models\User;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Mockery;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Siapkan mock Socialite yang mengembalikan user Google tertentu.
     */
    private function mockGoogleUser(string $id, string $email, ?bool $emailVerified = true): void
    {
        $abstractUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $abstractUser->shouldReceive('getId')->andReturn($id);
        $abstractUser->shouldReceive('getEmail')->andReturn($email);
        $abstractUser->user = $emailVerified === null ? [] : ['email_verified' => $emailVerified];

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($abstractUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_penautan_google_pertama_memerlukan_kata_sandi_lokal(): void
    {
        $user = User::factory()->create([
            'email' => 'pelanggan@gmail.com',
            'is_active' => true,
            // Akun hasil pendaftaran lokal: email belum pernah diverifikasi.
            'email_verified_at' => null,
        ]);

        $this->mockGoogleUser('google-abc-123', 'pelanggan@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
        $this->get(route('auth.google.confirm'))->assertOk()->assertSee('pelanggan@gmail.com');

        $this->post(route('auth.google.confirm.store'), ['password' => 'salah'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);

        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('customer.dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-abc-123', $user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull(session('google_link_pending'));
    }

    public function test_akun_yang_sudah_tertaut_tetap_bisa_masuk_google_langsung(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $user->forceFill(['google_id' => 'google-abc-123'])->save();
        $this->mockGoogleUser('google-abc-123', 'pelanggan@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('customer.dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('google_link_pending'));
    }

    public function test_google_dapat_ditautkan_kembali_setelah_reset_kata_sandi(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $user->forceFill(['google_id' => 'google-abc-123'])->save();
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
        $this->post(route('password.update.reset'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'sandi-baru-aman', 'password_confirmation' => 'sandi-baru-aman',
        ])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->google_id);

        $this->mockGoogleUser('google-abc-123', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        $this->post(route('auth.google.confirm.store'), ['password' => 'sandi-baru-aman'])
            ->assertRedirect(route('customer.dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-abc-123', $user->fresh()->google_id);
    }

    public function test_konfirmasi_tidak_dapat_dilewati_dan_sesi_kedaluwarsa_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->withSession(['google_link_pending' => [
            'user_id' => $user->id, 'email' => $user->email, 'google_id' => 'google-id', 'expires_at' => now()->subSecond()->timestamp,
        ]])->post(route('auth.google.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_perubahan_email_sebelum_konfirmasi_membatalkan_penautan(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->mockGoogleUser('google-id', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        $user->update(['email' => 'lain@example.com']);
        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_akun_nonaktif_sebelum_konfirmasi_tidak_dapat_ditautkan(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->mockGoogleUser('google-id', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        $user->forceFill(['is_active' => false])->save();
        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_subjek_google_tidak_dapat_ditautkan_ke_dua_akun(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $other = User::factory()->create();
        $this->mockGoogleUser('google-id', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        $other->forceFill(['google_id' => 'google-id'])->save();
        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_pembatasan_kata_sandi_penautan_berlaku_per_akun(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->mockGoogleUser('google-id', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
        \Illuminate\Support\Facades\RateLimiter::increment('google-link:'.$user->id, 60, 5);
        $this->post(route('auth.google.confirm.store'), ['password' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_email_belum_terdaftar_ditolak_dan_tidak_membuat_akun(): void
    {
        $this->mockGoogleUser('google-xyz-999', 'orangasing@gmail.com');

        $response = $this->get(route('auth.google.callback'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('google');
        // Sign-in only: tidak ada akun baru yang dibuat.
        $this->assertDatabaseMissing('users', ['email' => 'orangasing@gmail.com']);
        $this->get(route('login'))->assertOk()
            ->assertSee('data-no-splash="1"', false)
            ->assertSee('Akun dengan email ini belum terdaftar. Silakan daftar terlebih dahulu.')
            ->assertSee('class="alert alert-error" role="alert"', false);
    }

    public function test_google_invalid_state_shows_an_actionable_message_on_login(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('Sesi masuk Google tidak cocok atau sudah berakhir.');
    }

    public function test_google_failure_shows_a_generic_message_without_exposing_exception(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow(new \RuntimeException('rahasia-jangan-tampilkan'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('Gagal masuk dengan Google.')
            ->assertDontSee('rahasia-jangan-tampilkan');
    }

    public function test_google_http_failure_logs_only_safe_diagnostic_codes(): void
    {
        $request = new Request('POST', 'https://example.test/token?secret=rahasia');
        $error = new RequestException('rahasia', $request, new Response(400, [], 'rahasia'), null, ['errno' => 60]);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow($error);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        Log::shouldReceive('warning')->once()->with('Callback masuk Google gagal', [
            'exception_class' => RequestException::class,
            'http_status' => 400,
            'curl_errno' => 60,
        ]);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->get(route('login'))->assertOk()->assertDontSee('rahasia');
        $this->assertGuest();
    }

    public function test_akun_nonaktif_diblokir_walau_email_cocok(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@gmail.com',
            'is_active' => false,
        ]);

        $this->mockGoogleUser('google-555', 'nonaktif@gmail.com');

        $response = $this->get(route('auth.google.callback'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('google');
    }

    public function test_email_google_belum_terverifikasi_ditolak(): void
    {
        User::factory()->create([
            'email' => 'verified@gmail.com',
            'is_active' => true,
        ]);

        $this->mockGoogleUser('google-777', 'verified@gmail.com', emailVerified: false);

        $response = $this->get(route('auth.google.callback'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_google_login_rejects_missing_verification_or_subject(): void
    {
        User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->mockGoogleUser('google-id', 'pelanggan@gmail.com', emailVerified: null);
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_google_login_rejects_a_different_google_id_for_an_already_linked_account(): void
    {
        $user = User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $user->forceFill(['google_id' => 'existing-google-id'])->save();
        $this->mockGoogleUser('different-google-id', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertSame('existing-google-id', $user->fresh()->google_id);
    }

    public function test_google_login_requires_a_google_subject(): void
    {
        User::factory()->create(['email' => 'pelanggan@gmail.com', 'is_active' => true]);
        $this->mockGoogleUser('', 'pelanggan@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
