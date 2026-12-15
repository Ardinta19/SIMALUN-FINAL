<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');
    }

    public function test_tautan_reset_lama_dibatalkan_hanya_setelah_perubahan_sandi_berhasil(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $payload = ['password' => 'new-password', 'password_confirmation' => 'new-password'];

        $this->actingAs($user)->from('/profile')->put('/password', $payload + ['current_password' => 'salah'])
            ->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
        $this->put('/password', $payload + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }

    public function test_sandi_lama_dari_salinan_sesi_yang_usang_tidak_dapat_menimpa_sandi_baru(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('sandi-hasil-reset')]);

        $this->from('/profile')->put('/password', [
            'current_password' => 'password', 'password' => 'sandi-penimpa', 'password_confirmation' => 'sandi-penimpa',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->assertTrue(Hash::check('sandi-hasil-reset', $user->fresh()->password));
    }

    public function test_kata_sandi_saat_ini_non_teks_ditolak_sebelum_diperiksa_hasher(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => ['password'], 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * Cookie "ingat saya" di perangkat lain tidak boleh tetap berlaku setelah
     * pemilik akun mengganti kata sandinya.
     */
    public function test_mengganti_kata_sandi_merotasi_remember_token(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['remember_token' => 'token-lama'])->save();

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors();

        $token = $user->refresh()->remember_token;

        $this->assertNotSame('token-lama', $token);
        $this->assertSame(60, strlen((string) $token));
    }
}
