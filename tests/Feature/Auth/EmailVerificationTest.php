<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\VerifyEmailController;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_verifikasi_menolak_email_yang_berubah_setelah_model_sesi_dimuat(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'lama@example.com']);
        $staleUser = $user->fresh();
        $user->update(['email' => 'baru@example.com']);
        Event::fake([Verified::class]);

        // Mensimulasikan jeda setelah EmailVerificationRequest mengotorisasi
        // model lama, bukan mensimulasikan dua transaksi MySQL yang bersamaan.
        $request = EmailVerificationRequest::create('/verify-email/'.$user->id.'/'.sha1('lama@example.com'));
        $route = new Route('GET', '/verify-email/{id}/{hash}', []);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $staleUser);

        try {
            app(VerifyEmailController::class)($request);
            $this->fail('Tautan untuk alamat lama tidak boleh memverifikasi alamat baru.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertNull($user->fresh()->email_verified_at);
        Event::assertNotDispatched(Verified::class);
    }

    public function test_verifikasi_yang_sudah_selesai_tidak_memancarkan_event_lagi(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        Event::fake([Verified::class]);
        $this->actingAs($user)->get($url)->assertRedirect();
        $this->get($url)->assertRedirect();
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
