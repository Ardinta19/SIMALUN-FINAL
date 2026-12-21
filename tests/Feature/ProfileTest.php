<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\User;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public function test_halaman_edit_profil_dapat_ditampilkan(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);

        $response = $this
            ->actingAs($user)
            ->get('/profile/edit');

        $response->assertOk();
    }

    public function test_alamat_pendek_profile_mengarahkan_ke_profil_sesuai_peran(): void
    {
        // /profile hanya punya PATCH dan DELETE, jadi GET dulu berakhir 405.
        // Alamat pendek ini sering diketik langsung atau dibuka dari penanda.
        $customer = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);
        $this->actingAs($customer)
            ->get('/profile')
            ->assertRedirect(route('customer.profile'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get('/profile')
            ->assertRedirect(route('admin.profile'));
    }

    public function test_tamu_yang_membuka_profile_diarahkan_ke_halaman_masuk(): void
    {
        $this->get('/profile')->assertRedirect(route('login'));
    }

    public function test_profil_dapat_diperbarui_dengan_nama_email_dan_phone(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Nama Baru',
                'email' => 'baru@example.com',
                'profile_email_password' => 'password',
                'phone' => '81299990000',
            ]);

        $response->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('baru@example.com', $user->email);
        $this->assertSame('81299990000', $user->phone);
        $this->assertNull($user->email_verified_at);
    }

    public function test_status_verifikasi_email_tidak_berubah_ketika_email_tidak_diubah(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_perubahan_email_kedua_peran_memerlukan_kata_sandi_dan_menjaga_data_saat_gagal(): void
    {
        foreach (['customer', 'admin'] as $peran) {
            $user = User::factory()->create(['role' => $peran, 'phone' => $peran === 'admin' ? '81312345678' : '81212345678']);
            $user->forceFill(['google_id' => 'google-'.$peran])->save();
            $lama = $user->email;
            $payload = ['name' => 'Nama Baru', 'email' => $peran.'-baru@example.test', 'phone' => $user->phone];

            $this->actingAs($user)->from('/profile/edit')->patch('/profile', $payload)
                ->assertSessionHasErrors('profile_email_password');
            $this->from('/profile/edit')->patch('/profile', $payload + ['profile_email_password' => 'salah'])
                ->assertSessionHasErrors('profile_email_password')
                ->assertSessionMissing('_old_input.profile_email_password');
            $this->assertSame($lama, $user->fresh()->email);
            $this->assertSame('google-'.$peran, $user->fresh()->google_id);
            $this->assertNotSame('Nama Baru', $user->fresh()->name);

            $this->patch('/profile', $payload + ['profile_email_password' => 'password'])
                ->assertSessionHasNoErrors()->assertSessionHas('profile_google_unlinked', true);
            $this->assertSame($peran.'-baru@example.test', $user->fresh()->email);
            $this->assertNull($user->fresh()->google_id);
            $this->assertNull($user->fresh()->email_verified_at);
        }
    }

    public function test_sandi_konfirmasi_tidak_disimpan_di_old_input_bila_validasi_lain_gagal(): void
    {
        $user = User::factory()->create(['phone' => '81212345678']);
        $this->actingAs($user)->from('/profile/edit')->patch('/profile', [
            'name' => '', 'email' => 'baru@example.test', 'phone' => $user->phone,
            'profile_email_password' => 'rahasia-uji',
        ])->assertSessionHasErrors('name')->assertSessionMissing('_old_input.profile_email_password');
    }

    public function test_email_tidak_berubah_tidak_memerlukan_sandi_dan_tidak_melepas_google(): void
    {
        $user = User::factory()->create(['email' => 'uji@example.test', 'phone' => '81212345678']);
        $user->forceFill(['google_id' => 'google-lama'])->save();
        $this->actingAs($user)->patch('/profile', [
            'name' => 'Nama Baru', 'email' => 'UJI@example.test', 'phone' => $user->phone,
        ])->assertSessionHasNoErrors();
        $this->assertSame('uji@example.test', $user->fresh()->email);
        $this->assertSame('google-lama', $user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_baru_dinormalisasi_sebelum_disimpan(): void
    {
        $user = User::factory()->create(['phone' => '81212345678']);
        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name, 'email' => 'Baru@Example.Test', 'phone' => $user->phone,
            'profile_email_password' => 'password',
        ])->assertSessionHasNoErrors();
        $this->assertSame('baru@example.test', $user->fresh()->email);
    }

    public function test_sandi_perubahan_email_mempertahankan_spasi_di_tepi(): void
    {
        $user = User::factory()->create(['phone' => '81212345678', 'password' => '  sandi berjarak  ']);
        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name, 'email' => 'baru@example.test', 'phone' => $user->phone,
            'profile_email_password' => '  sandi berjarak  ',
        ])->assertSessionHasNoErrors();
        $this->assertSame('baru@example.test', $user->fresh()->email);
    }

    public function test_mengubah_email_membatalkan_token_reset_alamat_lama_dan_baru(): void
    {
        $user = User::factory()->create(['email' => 'lama@example.test', 'phone' => '81212345678']);
        $token = Password::broker()->createToken($user);
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
        DB::table('password_reset_tokens')->insert(['email' => 'baru@example.test', 'token' => 'token-lama']);

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name, 'email' => 'baru@example.test', 'phone' => $user->phone,
            'profile_email_password' => 'password',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'lama@example.test']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'baru@example.test']);
    }

    public function test_pembatasan_kata_sandi_perubahan_email_berlaku_per_akun(): void
    {
        $user = User::factory()->create(['phone' => '81212345678']);
        RateLimiter::increment('profile-email-change:'.$user->id, 60, 5);
        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name, 'email' => 'baru@example.test', 'phone' => $user->phone,
            'profile_email_password' => 'password',
        ])->assertSessionHasErrors('profile_email_password');
        $this->assertNotSame('baru@example.test', $user->fresh()->email);
    }

    public function test_user_dapat_menghapus_akunnya_sendiri(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        // User pakai SoftDeletes — terhapus berarti deleted_at terisi.
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_password_non_teks_tidak_dapat_menghapus_akun(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user)->from('/profile/edit')->delete('/profile', ['password' => ['password']])
            ->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->deleted_at);
    }

    public function test_sandi_lama_dari_sesi_usang_tidak_dapat_menghapus_akun(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('sandi-setelah-reset')]);

        $this->from('/profile/edit')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->deleted_at);
        $this->assertTrue(Hash::check('sandi-setelah-reset', $user->fresh()->password));
    }

    public function test_penghapusan_memeriksa_peran_terbaru_bukan_peran_di_sesi_usang(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['role' => 'admin']);

        $this->from('/profile/edit')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->deleted_at);
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_password_salah_membatalkan_penghapusan_akun(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '81234567890',
        ]);

        $response = $this
            ->actingAs($user)
            ->from('/profile/edit')
            ->delete('/profile', [
                'password' => 'salah-bukan-password',
            ]);

        $response->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh());
    }
    public function test_profile_pages_show_rental_navigation_and_accurate_account_notice(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($customer)->get(route('customer.profile'))->assertOk()->assertSee('Alamat tersimpan dapat dipilih saat checkout sewa')
            ->assertSee(route('profile.edit'))->assertSee(route('customer.addresses.create'))->assertSee(route('logout'))
            ->assertSee('Keluar dari akun')->assertSee('aria-label="Navigasi utama"', false)->assertDontSee('ui-avatars.com');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Data pesanan dan catatan transaksi dapat tetap tersimpan')->assertSee('for="profile-name"', false)->assertSee('for="profile-new-password"', false)->assertSee('aria-label="Navigasi utama"', false)->assertDontSee('Semua data pesanan akan ikut terhapus')->assertDontSee('ui-avatars.com');
        $this->actingAs($admin)->get(route('admin.profile'))->assertOk()->assertSee('Berkah Kreatif')->assertSee('Menunggu konfirmasi')->assertSee('Unit aktif')->assertSee(route('admin.rental.orders'))->assertSee(route('admin.rental.cashbook.index'))->assertDontSee('Tugaskan kurir')->assertDontSee('ui-avatars.com');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Berkah Kreatif')->assertDontSee('ui-avatars.com');
    }
    public function test_customer_profile_has_order_shortcut_and_order_list_remains_private(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $own = RentalOrder::create(['reference' => 'BK-UJI-PROFIL-001', 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $otherOrder = RentalOrder::create(['reference' => 'BK-UJI-PROFIL-002', 'customer_id' => $other->id, 'confirmation_deadline' => now()->addDay()]);

        $profile = $this->actingAs($customer)->get(route('customer.profile'))->assertOk();
        $profile->assertSee('id="profile-orders"', false)
            ->assertSee('Pesanan saya')
            ->assertSee('<a class="btn secondary" href="'.route('rental.orders.index').'">Lihat pesanan saya', false);
        $this->get(route('rental.orders.index'))->assertOk()->assertSee($own->reference)->assertDontSee($otherOrder->reference);
        $this->get(route('rental.orders.show', $otherOrder))->assertForbidden();
    }

    public function test_customer_profile_shows_only_their_primary_address_and_has_accessible_logout(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $customer->customerAddresses()->create(['label' => 'Rumah utama', 'recipient_name' => 'Penerima', 'full_address' => 'Jalan Mawar 8', 'is_primary' => true]);
        $other->customerAddresses()->create(['label' => 'Alamat rahasia', 'recipient_name' => 'Lain', 'full_address' => 'Jalan Rahasia', 'is_primary' => true]);
        $this->actingAs($customer)->get(route('customer.profile'))->assertOk()->assertSee('Rumah utama')
            ->assertSee('Jalan Mawar 8')->assertDontSee('Jalan Rahasia')
            ->assertSee('Keluar dari akun')->assertSee('Ya, keluar')->assertSee(route('logout'));
    }

    public function test_phone_uniqueness_is_checked_after_normalization(): void
    {
        $owner = User::factory()->create(['phone' => '81234567890']);
        $other = User::factory()->create(['phone' => '81399990000']);
        $this->actingAs($other)->from('/profile/edit')->patch('/profile', ['name' => $other->name, 'email' => $other->email, 'phone' => '+62 812-3456-7890'])
            ->assertSessionHasErrors('phone');
        $this->assertSame('81399990000', $other->fresh()->phone);
        $this->actingAs($owner)->patch('/profile', ['name' => $owner->name, 'email' => $owner->email, 'phone' => '0812-3456-7890'])
            ->assertSessionHasNoErrors();
        $this->assertSame('81234567890', $owner->fresh()->phone);
    }

    public function test_new_avatar_is_saved_before_the_old_avatar_is_removed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/old.jpg', 'old');
        $user = User::factory()->create(['phone' => '81234567890', 'avatar' => 'avatars/old.jpg']);
        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'avatar' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing('avatars/old.jpg');
        Storage::disk('public')->assertExists($user->fresh()->avatar);
    }

    public function test_hapus_avatar_menyimpan_berkas_yang_masih_dipakai_akun_lain(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/shared.jpg', 'gambar');
        $user = User::factory()->create(['avatar' => 'avatars/shared.jpg']);
        $other = User::factory()->create(['avatar' => 'avatars/shared.jpg']);
        $other->delete();

        $this->actingAs($user)->delete(route('profile.avatar.delete'))->assertSessionHas('status', 'avatar-deleted');
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertExists('avatars/shared.jpg');
    }

    public function test_hapus_avatar_tidak_menghapus_berkas_di_luar_direktori_avatar(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('catalog/foto.jpg', 'gambar katalog');
        $user = User::factory()->create(['avatar' => 'catalog/foto.jpg']);

        $this->actingAs($user)->delete(route('profile.avatar.delete'))->assertSessionHas('status', 'avatar-deleted');
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertExists('catalog/foto.jpg');
    }

    public function test_hapus_avatar_memakai_path_terbaru_bukan_salinan_sesi_usang(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/lama.jpg', 'lama');
        Storage::disk('public')->put('avatars/baru.jpg', 'baru');
        $user = User::factory()->create(['avatar' => 'avatars/lama.jpg']);
        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['avatar' => 'avatars/baru.jpg']);

        $this->delete(route('profile.avatar.delete'))->assertSessionHas('status', 'avatar-deleted');
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing('avatars/baru.jpg');
        // Path yang tidak lagi terpasang sebelum operasi ini tidak disentuh.
        Storage::disk('public')->assertExists('avatars/lama.jpg');
    }

    public function test_hapus_avatar_tidak_bersama_menghapus_berkas_sendiri(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/sendiri.jpg', 'gambar');
        $user = User::factory()->create(['avatar' => 'avatars/sendiri.jpg']);

        $this->actingAs($user)->delete(route('profile.avatar.delete'))->assertSessionHas('status', 'avatar-deleted');
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing('avatars/sendiri.jpg');
    }

    public function test_profile_and_address_forms_render_safely_after_non_scalar_retry(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'phone' => '81234567890']);

        $this->actingAs($user)->from('/profile/edit')->patch('/profile', ['name' => ['Budi'], 'phone' => '81234567890'])
            ->assertRedirect('/profile/edit')->assertSessionHasErrors('name');
        $this->get('/profile/edit')->assertOk()->assertDontSee('Array');

        $this->actingAs($user)->from(route('customer.addresses.create'))->post(route('customer.addresses.store'), [
            'label' => ['Rumah'], 'recipient_name' => ['Budi'], 'full_address' => ['Jalan panjang nomor satu'], 'latitude' => ['-3.8'],
        ])->assertRedirect(route('customer.addresses.create'))->assertSessionHasErrors(['label', 'recipient_name', 'full_address']);
        $this->get(route('customer.addresses.create'))->assertOk()->assertDontSee('Array')->assertSee('name="label"', false);
    }

    /**
     * Membuat satu unit pesanan untuk pelanggan. Diperlukan untuk menguji
     * penjagaan "masih ada pesanan berjalan" saat akun dinonaktifkan.
     */
    private function pesananBerjalan(User $customer, string $status = 'confirmed', string $progress = 'waiting'): RentalOrderUnit
    {
        $category = RentalCategory::firstOrCreate(['name' => 'Wisuda']);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id,
            'name' => 'Papan Uji',
            'base_price' => 100000,
            'price_unit' => 'day',
            'stock' => 3,
            'is_active' => true,
        ]);

        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        return $order->units()->create([
            'rental_product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->base_price,
            'price_unit' => 'day',
            'rental_amount' => 1,
            'starts_on' => '2026-12-10',
            'event_on' => '2026-12-10',
            'ends_on' => '2026-12-11',
            'recipient_name' => 'Penerima',
            'greeting' => 'Selamat',
            'delivery_method' => 'pickup',
            'return_method' => 'dropoff',
            'status' => $status,
            'progress' => $progress,
        ]);
    }

    public function test_pelanggan_dengan_pesanan_berjalan_tidak_bisa_menonaktifkan_akun(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'phone' => '81234567890']);
        $this->pesananBerjalan($customer);

        $this->actingAs($customer)
            ->from('/profile/edit')
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile/edit')
            ->assertSessionHasErrors('password');

        $this->assertNull($customer->fresh()->deleted_at);

        // Peringatannya sudah tampil di halaman, bukan hanya muncul setelah gagal.
        $this->actingAs($customer)->get('/profile/edit')->assertOk()->assertSee('selama masih ada pesanan yang berjalan');
    }

    public function test_pelanggan_tanpa_pesanan_berjalan_bisa_menonaktifkan_akun(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'phone' => '81234567890']);
        // Unit yang sudah selesai tidak boleh menahan penonaktifan.
        $this->pesananBerjalan($customer, 'confirmed', 'returned');

        $this->actingAs($customer)
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertSoftDeleted('users', ['id' => $customer->id]);
    }

    public function test_admin_terakhir_tidak_bisa_menghapus_akunnya(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/profile/edit')
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password');

        $this->assertNull($admin->fresh()->deleted_at);

        // Begitu ada admin aktif lain, penghapusan diizinkan.
        User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('users', ['id' => $admin->id]);
    }

    public function test_riwayat_pesanan_tetap_menampilkan_pelanggan_yang_dinonaktifkan(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'phone' => '81234567890', 'name' => 'Sari Wulandari']);

        $this->actingAs($customer)->delete('/profile', ['password' => 'password']);
        $this->assertSoftDeleted('users', ['id' => $customer->id]);

        $lain = User::factory()->create(['role' => 'customer', 'phone' => '81234567891']);
        $unit = $this->pesananBerjalan($lain);

        // Pesanan milik pelanggan yang sudah nonaktif: relasi tetap membawa nama
        // dan nomor HP supaya admin masih bisa mengantar dan menghubungi.
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $this->assertSame('Sari Wulandari', $order->fresh()->customer?->name);
        $this->assertNotNull($unit->fresh()->order->customer?->name);
    }
}
