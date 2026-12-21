<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LastActiveAdmin;
use App\Services\LastActiveAdminException;
use App\Services\UpdateUserByOperator;
use Illuminate\Support\Facades\DB;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Tes serial SQLite; bukan bukti locking MySQL/MariaDB. */
class LastActiveAdminTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    private function input(User $user, array $changes = []): array
    {
        return array_merge($user->only(['name', 'email', 'phone', 'gender', 'role']), $changes);
    }

    public function test_lock_admin_dalam_transaksi_ketika_belum_ada_admin(): void
    {
        $this->assertGreaterThanOrEqual(1, DB::transactionLevel());
        $this->assertSame([], app(LastActiveAdmin::class)->lockIds());
    }

    public function test_operator_tidak_boleh_menonaktifkan_atau_mengubah_peran_admin_terakhir(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $service = app(UpdateUserByOperator::class);
        foreach ([[$this->input($admin), false], [$this->input($admin, ['role' => 'customer']), true]] as [$input, $active]) {
            try {
                $service->apply($admin->fresh(), $input, $active, null);
                $this->fail('Admin terakhir tidak boleh dinonaktifkan atau diturunkan.');
            } catch (LastActiveAdminException $error) {
                $this->assertStringContainsString('satu-satunya', $error->getMessage());
            }
            $this->assertSame('admin', $admin->fresh()->role);
            $this->assertTrue($admin->fresh()->is_active);
        }
    }

    public function test_perubahan_admin_berurutan_menyisakan_satu_admin_aktif(): void
    {
        $first = User::factory()->admin()->create(['is_active' => true]);
        $second = User::factory()->admin()->create(['is_active' => true]);
        $inactive = User::factory()->admin()->create(['is_active' => false]);
        $service = app(UpdateUserByOperator::class);
        $updated = $service->apply($first->fresh(), $this->input($first, ['role' => 'customer']), true, null);
        $this->assertNotNull($updated, 'Snapshot operator harus diterima sebelum perubahan diuji.');
        $this->assertSame('customer', $first->fresh()->role);
        try {
            $service->apply($second->fresh(), $this->input($second), false, null);
            $this->fail('Admin aktif terakhir harus dipertahankan.');
        } catch (LastActiveAdminException) {
            $this->assertTrue($second->fresh()->is_active);
        }
        $this->assertFalse($inactive->fresh()->is_active);
        $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());
    }

    public function test_perintah_operator_menampilkan_alasan_saat_admin_terakhir_dinonaktifkan(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true, 'name' => 'Admin Uji', 'phone' => '81234567890']);
        $this->artisan('user:edit')
            ->expectsQuestion('Cari akun berdasarkan email / nomor HP / ID', $admin->email)
            ->expectsQuestion('Nama', $admin->name)
            ->expectsQuestion('Email', $admin->email)
            ->expectsQuestion('Nomor HP', $admin->phone)
            ->expectsChoice('Peran akun', 'admin', ['customer', 'admin'])
            ->expectsChoice('Jenis kelamin', '(lewati)', ['L', 'P', '(lewati)'])
            ->expectsChoice('Status akun', 'nonaktif', ['aktif', 'nonaktif'])
            ->expectsConfirmation('Ganti kata sandi?', 'no')
            ->expectsOutputToContain('satu-satunya akun admin')
            ->assertExitCode(1);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_hapus_profil_dan_perubahan_operator_mematuhi_aturan_yang_sama(): void
    {
        $first = User::factory()->admin()->create(['is_active' => true]);
        $second = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($first)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($first);
        $this->actingAs($second)->from('/profile/edit')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($second);
        try {
            app(UpdateUserByOperator::class)->apply($second->fresh(), $this->input($second, ['role' => 'customer']), true, null);
            $this->fail('Operator tidak boleh menurunkan admin aktif terakhir.');
        } catch (LastActiveAdminException) {
            $this->assertSame('admin', $second->fresh()->role);
        }
    }
}
