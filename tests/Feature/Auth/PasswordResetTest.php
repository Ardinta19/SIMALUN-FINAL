<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHas('status', __('passwords.sent'));
    }

    public function test_permintaan_berulang_dibatasi_per_akun_tanpa_membatalkan_token(): void
    {
        Notification::fake();
        Event::fake([PasswordResetLinkSent::class]);
        config(['auth.passwords.users.throttle' => 60]);
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));
        $notification = Notification::sent($user, ResetPasswordNotification::class)->first();
        $this->assertNotNull($notification);
        $token = $notification->token;
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        Event::assertDispatchedTimes(PasswordResetLinkSent::class, 1);
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertSessionHasNoErrors()->assertRedirect(route('password.request'));
    }

    public function test_perubahan_email_di_antara_pencarian_dan_kunci_tidak_mengirim_token(): void
    {
        Notification::fake();
        config(['auth.passwords.users.throttle' => 0]);
        $user = User::factory()->create(['email' => 'lama@example.test']);
        $existingToken = Password::broker()->createToken($user);
        $event = 'eloquent.retrieved: '.User::class;
        $changed = false;

        // Simulasikan perubahan antara pencarian awal dan pembacaan terkunci.
        // Ini menguji cabang penolakan, bukan konkurensi MySQL sebenarnya.
        Event::listen($event, function (User $found) use ($user, &$changed) {
            if (! $changed && $found->id === $user->id) {
                $changed = true;
                DB::table('users')->where('id', $user->id)->update(['email' => 'baru@example.test']);
            }
        });
        try {
            $this->post('/forgot-password', ['email' => 'lama@example.test'])
                ->assertSessionHas('status', __('passwords.sent'));
        } finally {
            Event::forget($event);
        }

        $this->assertTrue($changed);
        Notification::assertNothingSent();
        $this->assertTrue(Password::broker()->tokenExists($user, $existingToken));
        $this->assertSame('baru@example.test', $user->fresh()->email);
    }

    public function test_email_tidak_terdaftar_mendapat_pesan_umum_yang_sama(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'tidak-terdaftar@example.com'])
            ->assertSessionHas('status', __('passwords.sent'))
            ->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_token_tidak_valid_tidak_mengungkap_email_terdaftar(): void
    {
        $user = User::factory()->create();
        $payload = [
            'token' => 'token-palsu',
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ];

        foreach ([$user->email, 'tidak-terdaftar@example.com'] as $email) {
            $this->post('/reset-password', $payload + ['email' => $email])
                ->assertSessionHasErrors(['email' => __('passwords.token')]);
        }
    }

    public function test_input_reset_bukan_teks_ditolak_dan_token_tidak_disimpan_di_old_input(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $payload = ['email' => $user->email, 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'];

        $this->from('/forgot-password')->post('/reset-password', $payload + ['token' => ['tidak-valid']])
            ->assertSessionHasErrors('token')->assertSessionMissing('_old_input.token');
        $this->from('/forgot-password')->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'pendek', 'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.token');
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
    }

    public function test_email_huruf_besar_dapat_meminta_dan_memakai_token_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'uji@example.test']);
        $this->post('/forgot-password', ['email' => 'UJI@EXAMPLE.TEST'])
            ->assertSessionHas('status', __('passwords.sent'));
        $notification = Notification::sent($user, ResetPasswordNotification::class)->first();
        $this->assertNotNull($notification);
        $payload = ['token' => $notification->token, 'email' => 'UJI@EXAMPLE.TEST',
            'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'];
        $this->post('/reset-password', $payload)->assertSessionHasNoErrors();
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->get('/reset-password/'.$token);

        $response->assertStatus(200);
    }

    public function test_halaman_token_reset_membatasi_cache_dan_referrer(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]));
        $response->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('password.request'));
    }

    public function test_reset_berhasil_melepas_google_lama_tetapi_token_gagal_tidak(): void
    {
        $user = User::factory()->create(['email' => 'pemulihan@example.test']);
        $user->forceFill(['google_id' => 'google-lama'])->save();
        $token = Password::broker()->createToken($user);
        $payload = ['email' => $user->email, 'password' => 'sandi-baru-aman', 'password_confirmation' => 'sandi-baru-aman'];

        $this->post('/reset-password', $payload + ['token' => 'token-salah'])->assertSessionHasErrors('email');
        $this->assertSame('google-lama', $user->fresh()->google_id);
        $this->post('/reset-password', $payload + ['token' => $token])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->google_id);
    }

    /**
     * Surel pemulihan harus memakai template aplikasi ini, bukan template
     * bawaan Laravel yang berbahasa Inggris. Sebelumnya controller mengirim
     * `new ResetPassword(...)` langsung, sehingga override
     * `User::sendPasswordResetNotification()` dan view
     * `emails/reset-password.blade.php` tidak pernah terpakai.
     */
    public function test_surel_reset_memakai_notifikasi_berbahasa_indonesia(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_tautan_reset_memakai_app_url_bukan_host_dari_permintaan(): void
    {
        Notification::fake();
        config(['app.url' => 'https://simalun.example.test']);
        $user = User::factory()->create();

        $this->withHeaders([
            'Host' => 'penyerang.example.test',
            'X-Forwarded-Host' => 'penyerang.example.test',
            'X-Forwarded-Proto' => 'https',
        ])->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));

        $notification = Notification::sent($user, ResetPasswordNotification::class)->first();
        $this->assertNotNull($notification);
        $html = $notification->toMail($user)->render();
        $this->assertStringContainsString('https://simalun.example.test/reset-password/', $html);
        $this->assertStringNotContainsString('penyerang.example.test', $html);
    }

    public function test_isi_surel_reset_berbahasa_indonesia_dan_bermerek_toko(): void
    {
        $user = User::factory()->create(['name' => 'Sari Wulandari']);
        $token = Password::broker()->createToken($user);

        $mail = (new ResetPasswordNotification($token))->toMail($user);
        $html = $mail->render();

        $this->assertStringContainsString('Halo, Sari Wulandari', $html);
        $this->assertStringContainsString('Atur ulang kata sandi', $html);
        $this->assertStringContainsString('Berkah Kreatif', $html);
        $this->assertStringNotContainsString('Reset Password Notification', (string) $mail->subject);
    }

    /**
     * Kata sandi direset karena akun mungkin sudah dibobol. Sesi yang terlanjur
     * terbuka di perangkat lain harus ikut diputus, bukan hanya kata sandinya
     * yang berganti.
     */
    public function test_reset_kata_sandi_memutus_sesi_lain(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        foreach (['sesi-lama-1', 'sesi-lama-2'] as $id) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Peramban lain',
                'payload' => '',
                'last_activity' => time(),
            ]);
        }

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }
}
