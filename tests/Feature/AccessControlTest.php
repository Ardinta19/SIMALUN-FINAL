<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalUniversity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pembatasan akses tingkat HTTP.
 *
 * Muncul dari laporan "kenapa customer bisa akses role admin". Yang diuji di
 * sini adalah jawaban server, bukan tampilan: tamu diarahkan masuk, pelanggan
 * tidak bisa membuka maupun menulis ke area admin, dan peran tidak bisa
 * dinaikkan lewat formulir mana pun yang terbuka untuk pelanggan.
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function pengguna(string $peran): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $peran])->save();

        return $user->refresh();
    }

    /** @return array<int, string> */
    public static function halamanAdmin(): array
    {
        return [
            'admin.dashboard' => ['admin.dashboard'],
            'admin.catalog.index' => ['admin.catalog.index'],
            'admin.rental.orders' => ['admin.rental.orders'],
            'admin.rental.cashbook.index' => ['admin.rental.cashbook.index'],
            'admin.rental.universities.index' => ['admin.rental.universities.index'],
            'admin.audit.index' => ['admin.audit.index'],
        ];
    }

    public function test_tamu_diarahkan_masuk_untuk_setiap_halaman_admin(): void
    {
        foreach (self::halamanAdmin() as $label => $argumen) {
            $this->get(route($label))->assertRedirect(route('login'));
        }
    }

    public function test_pelanggan_tidak_bisa_membuka_halaman_admin(): void
    {
        $pelanggan = $this->pengguna('customer');

        foreach (self::halamanAdmin() as $label => $argumen) {
            $jawaban = $this->actingAs($pelanggan)->get(route($label));

            $jawaban->assertRedirect(route('customer.dashboard'));
            $this->assertSame(
                '/customer/dashboard',
                parse_url((string) $jawaban->headers->get('Location'), PHP_URL_PATH),
                "Pelanggan tidak boleh sampai ke halaman admin '{$label}'."
            );
        }
    }

    public function test_pelanggan_yang_menulis_ke_area_admin_tidak_mengubah_data(): void
    {
        $pelanggan = $this->pengguna('customer');

        $this->actingAs($pelanggan)
            ->post(route('admin.catalog.categories.store'), ['name' => 'Kategori Sisipan'])
            ->assertRedirect(route('customer.dashboard'));

        $this->actingAs($pelanggan)
            ->post(route('admin.rental.universities.store'), [
                'name' => 'Kampus Sisipan',
                'delivery_fee' => 20000,
                'collection_fee' => 30000,
            ])
            ->assertRedirect(route('customer.dashboard'));

        $this->assertSame(0, RentalCategory::where('name', 'Kategori Sisipan')->count());
        $this->assertSame(0, RentalUniversity::where('name', 'Kampus Sisipan')->count());
    }

    public function test_admin_tidak_berada_di_area_pelanggan(): void
    {
        $admin = $this->pengguna('admin');

        $this->actingAs($admin)
            ->get(route('customer.dashboard'))
            ->assertRedirect(route('dashboard.admin'));
    }

    public function test_admin_tetap_bisa_membuka_kelola_katalog(): void
    {
        $admin = $this->pengguna('admin');

        $this->actingAs($admin)->get(route('admin.catalog.index'))->assertOk();
    }

    public function test_peran_tidak_bisa_dinaikkan_lewat_formulir_profil(): void
    {
        $pelanggan = $this->pengguna('customer');

        $this->actingAs($pelanggan)->patch(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'baru@contoh.test',
            'profile_email_password' => 'password',
            'phone' => '81234567890',
            'role' => 'admin',
            'is_active' => false,
        ]);

        $pelanggan->refresh();

        $this->assertSame('customer', $pelanggan->role);
        $this->assertTrue((bool) $pelanggan->is_active);
    }

    public function test_pendaftaran_selalu_menghasilkan_pelanggan(): void
    {
        $this->post(route('register.post'), [
            'name' => 'Pendaftar Baru',
            'gender' => 'L',
            'phone' => '81234567890',
            'email' => 'pendaftar@contoh.test',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
            'address' => 'Jl. Mawar No. 7, Mayang Mangurai',
            'terms' => true,
            'role' => 'admin',
            'is_active' => false,
        ]);

        $baru = User::where('email', 'pendaftar@contoh.test')->first();
        $this->assertNotNull($baru, 'Pendaftaran gagal: akun tidak terbentuk.');
        $this->assertSame('customer', $baru->role);
    }

    public function test_etalase_tidak_menampilkan_tautan_admin_kepada_tamu_dan_pelanggan(): void
    {
        $this->get(route('welcome'))->assertOk()->assertDontSee('/admin/katalog', false);

        $this->actingAs($this->pengguna('customer'))
            ->get(route('welcome'))
            ->assertOk()
            ->assertDontSee('/admin/katalog', false)
            ->assertDontSee('/admin/sewa', false)
            ->assertDontSee('/admin/buku-kas', false);
    }

    public function test_etalase_menampilkan_tautan_admin_hanya_saat_masuk_sebagai_admin(): void
    {
        $this->actingAs($this->pengguna('admin'))
            ->get(route('welcome'))
            ->assertOk()
            ->assertSee('/admin/katalog', false)
            ->assertSee('Mode admin');
    }

    public function test_pelanggan_tidak_bisa_membuka_ringkasan_pesanan_orang_lain(): void
    {
        $pemilik = $this->pengguna('customer');
        $penyusup = $this->pengguna('customer');

        $pesanan = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $pemilik->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $this->actingAs($penyusup)
            ->get(route('rental.receipt', $pesanan))
            ->assertForbidden();
    }
}
