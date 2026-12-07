<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReleaseDeletedCustomerIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_membebaskan_identitas_satu_pelanggan_terhapus_tanpa_menghapus_akun(): void
    {
        $old = User::factory()->create([
            'role' => 'customer', 'is_active' => true, 'phone' => '81234567890',
            'email' => 'penguji@example.com', 'google_id' => 'google-test-123',
        ]);
        $old->delete();
        DB::table('password_reset_tokens')->insert(['email' => $old->email, 'token' => 'old-token']);
        $other = User::factory()->create(['role' => 'customer']);

        $this->artisan('user:release-deleted-test-identity')
            ->expectsQuestion('Email akun pelanggan terhapus yang akan dilepaskan', 'penguji@example.com')
            ->expectsConfirmation('Pastikan ini akun uji yang tepat dan lepaskan identitasnya?', 'yes')
            ->assertSuccessful();

        $this->assertSoftDeleted('users', ['id' => $old->id]);
        $this->assertDatabaseHas('users', ['id' => $old->id, 'email' => null, 'phone' => null, 'google_id' => null]);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'email' => $other->email]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'penguji@example.com']);

        $this->post('/register', [
            'name' => 'Pengguna Uji Baru', 'gender' => 'L', 'phone' => '081234567890',
            'email' => 'penguji@example.com', 'password' => 'rahasia12345', 'password_confirmation' => 'rahasia12345',
            'address' => 'Alamat fiktif untuk pengujian', 'terms' => true,
        ])->assertRedirect(route('customer.dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'penguji@example.com', 'phone' => '81234567890', 'google_id' => null]);
    }

    public function test_tidak_memproses_akun_aktif_admin_atau_akun_yang_dinonaktifkan(): void
    {
        $active = User::factory()->create(['role' => 'customer', 'email' => 'aktif@example.com']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $admin->delete();
        $blocked = User::factory()->create(['role' => 'customer', 'email' => 'blokir@example.com', 'is_active' => false]);
        $blocked->delete();
        foreach ([$active, $admin, $blocked] as $user) {
            $this->artisan('user:release-deleted-test-identity')
                ->expectsQuestion('Email akun pelanggan terhapus yang akan dilepaskan', $user->email)
                ->assertFailed();
            $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
        }
    }

    public function test_konfirmasi_ditolak_tidak_mengubah_identitas(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'email' => 'batal@example.com']);
        $user->delete();
        $this->artisan('user:release-deleted-test-identity')
            ->expectsQuestion('Email akun pelanggan terhapus yang akan dilepaskan', $user->email)
            ->expectsConfirmation('Pastikan ini akun uji yang tepat dan lepaskan identitasnya?', 'no')
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
    }

    public function test_tidak_berjalan_pada_lingkungan_produksi(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->artisan('user:release-deleted-test-identity')->assertFailed();
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
