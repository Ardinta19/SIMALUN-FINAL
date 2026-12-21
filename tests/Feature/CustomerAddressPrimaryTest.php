<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

class CustomerAddressPrimaryTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public function test_alamat_utama_berubah_dan_dipromosikan_saat_dihapus(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $data = ['label' => 'Rumah', 'recipient_name' => 'Budi', 'full_address' => 'Jalan Mawar nomor 10'];
        $this->actingAs($user)->post(route('customer.addresses.store'), $data)->assertRedirect();
        $first = $user->customerAddresses()->firstOrFail();
        $this->assertTrue($first->is_primary);
        $this->post(route('customer.addresses.store'), array_merge($data, ['label' => 'Kantor', 'is_primary' => '1']))->assertRedirect();
        $second = $user->customerAddresses()->where('label', 'Kantor')->firstOrFail();
        $this->assertFalse($first->refresh()->is_primary);
        $this->assertTrue($second->is_primary);
        // Aksi berulang pada alamat yang sudah utama tidak boleh mengosongkan utama.
        $this->patch(route('customer.addresses.set-primary', $second))->assertRedirect();
        $this->assertTrue($second->refresh()->is_primary);
        $this->put(route('customer.addresses.update', $second), array_merge($data, ['label' => 'Kantor', 'is_primary' => '1']))->assertRedirect();
        $this->assertTrue($second->refresh()->is_primary);
        $this->patch(route('customer.addresses.set-primary', $first))->assertRedirect();
        $this->assertTrue($first->refresh()->is_primary);
        $this->assertFalse($second->refresh()->is_primary);
        $this->delete(route('customer.addresses.destroy', $first))->assertRedirect();
        $this->assertTrue($second->refresh()->is_primary);
        $this->assertSame(1, $user->customerAddresses()->where('is_primary', true)->count());
    }

    public function test_simpan_profil_dan_alamat_milik_orang_lain(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $data = ['label' => 'Rumah', 'recipient_name' => 'Budi', 'full_address' => 'Jalan Mawar nomor 10'];
        $foreign = $other->customerAddresses()->create($data + ['is_primary' => true]);
        $this->actingAs($user)->post(route('profile.primary-address'), $data)->assertRedirect();
        $mine = $user->customerAddresses()->firstOrFail();
        $this->assertTrue($mine->is_primary);
        $this->post(route('profile.primary-address'), array_merge($data, ['label' => 'Diubah']))->assertRedirect();
        $this->assertSame(1, $user->customerAddresses()->count());
        $this->assertSame('Diubah', $mine->refresh()->label);
        $this->patch(route('customer.addresses.set-primary', $foreign))->assertForbidden();
        $this->delete(route('customer.addresses.destroy', $foreign))->assertForbidden();
        $this->assertTrue($foreign->refresh()->is_primary);
    }
}
