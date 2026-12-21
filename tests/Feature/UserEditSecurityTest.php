<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UpdateUserByOperator;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Mockery;
use Tests\TestCase;

class UserEditSecurityTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    private function akun(): User
    {
        $user = User::factory()->create([
            'name' => 'Akun Uji', 'email' => 'lama@example.com', 'phone' => '81234567890',
            'role' => 'customer', 'gender' => null, 'is_active' => true,
        ]);
        $user->forceFill(['google_id' => 'google-lama', 'remember_token' => 'remember-lama', 'email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function input(User $user, array $changes = []): array
    {
        return array_merge($user->only(['name', 'email', 'phone', 'gender', 'role']), $changes);
    }

    public function test_perubahan_email_membatalkan_kedua_token_dan_memutus_identitas_lama(): void
    {
        $user = $this->akun();
        $broker = Password::broker();
        $tokenLama = $broker->createToken($user);
        $alamatBaru = new User;
        $alamatBaru->email = 'baru@example.com';
        $tokenBaru = $broker->createToken($alamatBaru);

        $updated = app(UpdateUserByOperator::class)->apply($user, $this->input($user, ['email' => 'baru@example.com']), true, null);

        $this->assertNotNull($updated);
        $this->assertSame('baru@example.com', $updated->fresh()->email);
        $this->assertNull($updated->fresh()->google_id);
        $this->assertNull($updated->fresh()->email_verified_at);
        $this->assertNotSame('remember-lama', $updated->fresh()->remember_token);
        $this->assertFalse($broker->tokenExists($user, $tokenLama));
        $this->assertFalse($broker->tokenExists($alamatBaru, $tokenBaru));
    }

    public function test_perubahan_sandi_operator_memutus_google_dan_token_tanpa_mengubah_verifikasi_email(): void
    {
        $user = $this->akun();
        $token = Password::broker()->createToken($user);
        $verifiedAt = $user->email_verified_at->toDateTimeString();

        $updated = app(UpdateUserByOperator::class)->apply($user, $this->input($user), true, 'sandi-baru-aman');

        $this->assertTrue(Hash::check('sandi-baru-aman', $updated->fresh()->password));
        $this->assertNull($updated->fresh()->google_id);
        $this->assertSame($verifiedAt, $updated->fresh()->email_verified_at->toDateTimeString());
        $this->assertNotSame('remember-lama', $updated->fresh()->remember_token);
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }

    public function test_menghapus_email_sekaligus_mengganti_sandi_membatalkan_token_lama(): void
    {
        $user = $this->akun();
        $token = Password::broker()->createToken($user);
        $updated = app(UpdateUserByOperator::class)->apply($user, $this->input($user, ['email' => null]), true, 'sandi-baru-aman');

        $this->assertNull($updated->fresh()->email);
        $this->assertNull($updated->fresh()->email_verified_at);
        $this->assertNull($updated->fresh()->google_id);
        $this->assertTrue(Hash::check('sandi-baru-aman', $updated->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }

    public function test_perubahan_nama_dan_kapital_email_saja_tidak_memutus_identitas(): void
    {
        $user = $this->akun();
        $token = Password::broker()->createToken($user);
        $updated = app(UpdateUserByOperator::class)->apply($user, $this->input($user, [
            'name' => 'Nama Baru', 'email' => 'LAMA@EXAMPLE.COM',
        ]), true, null);

        $this->assertSame('Nama Baru', $updated->fresh()->name);
        $this->assertSame('lama@example.com', $updated->fresh()->email);
        $this->assertSame('google-lama', $updated->fresh()->google_id);
        $this->assertSame('remember-lama', $updated->fresh()->remember_token);
        $this->assertNotNull($updated->fresh()->email_verified_at);
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
    }

    public function test_snapshot_usang_dan_akun_terhapus_ditolak_tanpa_membatalkan_token(): void
    {
        $user = $this->akun();
        $token = Password::broker()->createToken($user);
        $data = $this->input($user, ['email' => 'baru@example.com']);
        DB::table('users')->where('id', $user->id)->update(['name' => 'Diubah dari sesi lain']);

        $this->assertNull(app(UpdateUserByOperator::class)->apply($user, $data, true, 'sandi-baru-aman'));
        $this->assertSame('Diubah dari sesi lain', $user->fresh()->name);
        $this->assertSame('google-lama', $user->fresh()->google_id);
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
        $user->fresh()->delete();
        $this->assertNull(app(UpdateUserByOperator::class)->apply($user, $data, true, null));
    }

    public function test_kegagalan_pembatalan_token_kedua_membatalkan_transaksi_database(): void
    {
        $user = $this->akun();
        $broker = Password::broker();
        $token = $broker->createToken($user);
        $proxy = Mockery::mock();
        $calls = 0;
        $proxy->shouldReceive('deleteToken')->twice()->andReturnUsing(function ($account) use ($broker, &$calls) {
            if (++$calls === 2) throw new \RuntimeException('simulasi broker gagal');
            $broker->deleteToken($account);
        });
        Password::shouldReceive('broker')->andReturn($proxy);

        try {
            app(UpdateUserByOperator::class)->apply($user, $this->input($user, ['email' => 'baru@example.com']), true, null);
            $this->fail('Kegagalan broker seharusnya diteruskan.');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulasi broker gagal', $error->getMessage());
        }
        $this->assertSame('lama@example.com', $user->fresh()->email);
        $this->assertSame('google-lama', $user->fresh()->google_id);
        $this->assertTrue($broker->tokenExists($user, $token));
    }

    public function test_perintah_operator_menggunakan_alur_perubahan_sandi_yang_baru(): void
    {
        $user = $this->akun();
        $token = Password::broker()->createToken($user);

        $this->artisan('user:edit')
            ->expectsQuestion('Cari akun berdasarkan email / nomor HP / ID', $user->email)
            ->expectsQuestion('Nama', $user->name)
            ->expectsQuestion('Email', $user->email)
            ->expectsQuestion('Nomor HP', $user->phone)
            ->expectsChoice('Peran akun', 'customer', ['customer', 'admin'])
            ->expectsChoice('Jenis kelamin', '(lewati)', ['L', 'P', '(lewati)'])
            ->expectsChoice('Status akun', 'aktif', ['aktif', 'nonaktif'])
            ->expectsConfirmation('Ganti kata sandi?', 'yes')
            ->expectsQuestion('Password baru (min. 8 karakter)', 'sandi-baru-aman')
            ->expectsQuestion('Ulangi kata sandi baru', 'sandi-baru-aman')
            ->expectsOutputToContain('memutus tautan Google')
            ->assertExitCode(0);

        $this->assertTrue(Hash::check('sandi-baru-aman', $user->fresh()->password));
        $this->assertNull($user->fresh()->google_id);
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }
}
