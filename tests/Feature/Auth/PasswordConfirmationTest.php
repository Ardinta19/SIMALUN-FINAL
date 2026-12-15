<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertStatus(200);
    }

    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
    }

    public function test_confirmation_uses_the_logged_in_account_when_emails_are_missing(): void
    {
        User::factory()->create([
            'email' => null,
            'password' => 'sandi-akun-lain',
        ]);
        $user = User::factory()->create([
            'email' => null,
            'password' => 'sandi-akun-sendiri',
        ]);

        $this->actingAs($user)->post('/confirm-password', [
            'password' => 'sandi-akun-lain',
        ])->assertSessionHasErrors('password')->assertSessionMissing('auth.password_confirmed_at');

        $this->post('/confirm-password', [
            'password' => 'sandi-akun-sendiri',
        ])->assertSessionHasNoErrors()->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_password_confirmation_rejects_non_string_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/confirm-password', [
            'password' => ['bukan-teks'],
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors();
    }
}
