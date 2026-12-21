<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pengalaman pencarian di etalase dan daftar pesanan pelanggan.
 *
 * Yang dijaga: saran saat mengetik tidak membocorkan data pelanggan lain,
 * salah ketik tidak berakhir di halaman kosong tanpa penjelasan, dan halaman
 * kosong selalu memberi jalan keluar.
 */
class SearchExperienceTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    private function kategori(string $nama = 'Ucapan'): RentalCategory
    {
        return RentalCategory::create(['name' => $nama, 'is_active' => true]);
    }

    private function papan(string $nama, RentalCategory $kategori, bool $aktif = true): RentalProduct
    {
        return RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => $nama,
            'base_price' => 350000,
            'price_unit' => 'event',
            'stock' => 3,
            'is_active' => $aktif,
        ]);
    }

    public function test_saran_katalog_hanya_memuat_papan_aktif(): void
    {
        $kategori = $this->kategori();
        $this->papan('Papan Ucapan Bunga', $kategori);
        $this->papan('Papan Ucapan Arsip', $kategori, false);

        $respons = $this->getJson(route('search.suggest', ['scope' => 'katalog', 'q' => 'ucapan']))->assertOk();

        $respons->assertJsonPath('total', 1);
        $this->assertStringContainsString('Papan Ucapan Bunga', (string) $respons->getContent());
        $this->assertStringNotContainsString('Papan Ucapan Arsip', (string) $respons->getContent());
    }

    public function test_saran_menawarkan_koreksi_saat_tidak_ada_yang_cocok(): void
    {
        $kategori = $this->kategori();
        $this->papan('Papan Ucapan Bunga', $kategori);

        // "ucapn" bukan potongan kata apa pun: pencarian biasa tidak
        // menemukannya, jadi koreksi memang perlu ditawarkan. ("ucapa" justru
        // potongan "ucapan" sehingga sudah ditemukan tanpa koreksi.)
        $this->getJson(route('search.suggest', ['scope' => 'katalog', 'q' => 'ucapn']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('koreksi', 'Papan Ucapan Bunga');
    }

    public function test_saran_pesanan_tidak_membocorkan_pesanan_pelanggan_lain(): void
    {
        $pemilik = User::factory()->create();
        $pemilik->forceFill(['role' => 'customer'])->save();
        $lain = User::factory()->create();
        $lain->forceFill(['role' => 'customer'])->save();

        RentalOrder::create([
            'reference' => 'BK-261127-001',
            'customer_id' => $pemilik->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $this->actingAs($pemilik)
            ->getJson(route('search.suggest', ['scope' => 'pesanan', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Pelanggan lain tidak boleh menerima referensi itu lewat saran.
        $this->actingAs($lain)
            ->getJson(route('search.suggest', ['scope' => 'pesanan', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 0);

        // Tamu pun tidak.
        auth()->logout();
        $this->getJson(route('search.suggest', ['scope' => 'pesanan', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_pola_menyerupai_sql_dalam_saran_pesanan_diperlakukan_sebagai_nilai(): void
    {
        $pemilik = User::factory()->create(['role' => 'customer']);
        $lain = User::factory()->create(['role' => 'customer']);
        $order = RentalOrder::create([
            'reference' => 'BK-PRIVAT-001', 'customer_id' => $lain->id, 'confirmation_deadline' => now()->addDay(),
        ]);
        $input = "' OR 1=1 -- ";
        // Controller memang memangkas spasi tepi sebelum menyusun binding.
        $nilai = '%'.trim($input).'%';
        $kueri = [];
        DB::listen(function ($query) use (&$kueri) { $kueri[] = $query; });

        $this->actingAs($pemilik)->getJson(route('search.suggest', ['scope' => 'pesanan', 'q' => $input]))
            ->assertOk()->assertJsonPath('total', 0)->assertDontSee($order->reference);

        $cocok = collect($kueri)->first(fn ($query) => str_contains(strtolower($query->sql), 'rental_orders')
            && in_array($nilai, $query->bindings, true));
        $this->assertNotNull($cocok, 'Pola pencarian tidak ditemukan dalam binding kueri pesanan.');
        $this->assertStringNotContainsString(trim($input), $cocok->sql);
        $this->assertStringContainsString('?', $cocok->sql);
    }

    public function test_pola_sql_di_saran_katalog_dan_admin_tetap_menjadi_binding(): void
    {
        $this->papan('Papan Uji', $this->kategori());
        $customer = User::factory()->customer()->create();
        RentalOrder::create([
            'reference' => 'BK-PRIVAT-002', 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay(),
        ]);
        $admin = User::factory()->admin()->create();
        $input = "' OR 1=1 -- ";
        $nilai = '%'.trim($input).'%';
        $kueri = [];
        DB::listen(function ($query) use (&$kueri) { $kueri[] = $query; });

        foreach (['katalog' => 'rental_products', 'admin' => 'rental_orders'] as $scope => $table) {
            $kueri = [];
            $this->actingAs($admin)->getJson(route('search.suggest', ['scope' => $scope, 'q' => $input]))
                ->assertOk()->assertJsonPath('total', 0)->assertDontSee('BK-PRIVAT-002');
            $cocok = collect($kueri)->first(fn ($query) => str_contains(strtolower($query->sql), $table)
                && in_array($nilai, $query->bindings, true));
            $this->assertNotNull($cocok, "Pola pencarian {$scope} harus menjadi binding.");
            $this->assertStringNotContainsString(trim($input), $cocok->sql);
            $this->assertStringContainsString('?', $cocok->sql);
        }
    }

    public function test_salah_ketik_dikoreksi_dan_ditulis_terus_terang(): void
    {
        $kategori = $this->kategori();
        $this->papan('Papan Ucapan Bunga', $kategori);

        $this->get(route('welcome', ['q' => 'ucapn']))
            ->assertOk()
            ->assertSee('Menampilkan hasil untuk')
            ->assertSee('Papan Ucapan Bunga');
    }

    public function test_pencarian_tanpa_hasil_memberi_jalan_keluar(): void
    {
        $this->papan('Papan Ucapan Bunga', $this->kategori());

        $this->get(route('welcome', ['q' => 'zzzzzz']))
            ->assertOk()
            ->assertSee('Tidak ada yang cocok dengan')
            ->assertSee('Hapus kata kunci')
            ->assertSee('Lihat semua papan')
            // Cakupan pencarian dijelaskan, bukan ditebak pengguna.
            ->assertSee('Mencari di: nama papan dan kategori');
    }

    public function test_kotak_pencarian_pesanan_menyebut_cakupannya(): void
    {
        $pelanggan = User::factory()->create();
        $pelanggan->forceFill(['role' => 'customer'])->save();

        $this->actingAs($pelanggan)
            ->get(route('rental.orders.index'))
            ->assertOk()
            ->assertSee('Mencari di: pesananmu sendiri')
            ->assertSee('data-bk-search-scope="pesanan"', false);
    }

    /** @return array{0: User, 1: RentalOrder} */
    private function pesananPelanggan(string $namaPelanggan, string $referensi, string $penerima): array
    {
        $pelanggan = User::factory()->create();
        $pelanggan->forceFill(['role' => 'customer', 'name' => $namaPelanggan])->save();

        $order = RentalOrder::create([
            'reference' => $referensi,
            'customer_id' => $pelanggan->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $papan = $this->papan('Papan Ucapan Bunga', $this->kategori());

        $order->units()->create([
            'rental_product_id' => $papan->id,
            'product_name' => $papan->name,
            'recipient_name' => $penerima,
            'greeting' => 'Selamat menempuh hidup baru',
            'unit_price' => 350000,
            'price_unit' => 'event',
            'rental_amount' => 1,
            'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3),
            'ends_on' => now()->addDays(3),
            'delivery_method' => 'pickup',
            'return_method' => 'dropoff',
            'status' => 'pending',
        ]);

        return [$pelanggan, $order];
    }

    public function test_saran_admin_terbuka_hanya_untuk_admin(): void
    {
        [, $order] = $this->pesananPelanggan('Siti Rahma', 'BK-261127-009', 'Rani');

        // Tamu dan pelanggan menerima daftar kosong, bukan kebocoran.
        $this->getJson(route('search.suggest', ['scope' => 'admin', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 0);

        $pelanggan = User::factory()->create();
        $pelanggan->forceFill(['role' => 'customer'])->save();
        $this->actingAs($pelanggan)
            ->getJson(route('search.suggest', ['scope' => 'admin', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 0);

        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)
            ->getJson(route('search.suggest', ['scope' => 'admin', 'q' => 'BK-261127']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('saran.0.label', 'BK-261127-009')
            ->assertJsonPath('saran.0.url', route('admin.rental.orders.show', $order));

        // Nama penerima dan nama pelanggan juga dikenali admin.
        $this->actingAs($admin)
            ->getJson(route('search.suggest', ['scope' => 'admin', 'q' => 'Rani']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($admin)
            ->getJson(route('search.suggest', ['scope' => 'admin', 'q' => 'Siti Rahma']))
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_pencarian_admin_menyebut_cakupan_dan_menawarkan_jalan_keluar(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)
            ->get(route('admin.rental.orders', ['q' => 'zzzzzz']))
            ->assertOk()
            ->assertSee('Mencari di: nomor referensi, nama atau telepon pelanggan, nama penerima, dan nama papan')
            ->assertSee('Tidak ada pesanan untuk')
            ->assertSee('Hapus kata kunci');

        $this->actingAs($admin)
            ->get(route('admin.rental.orders', ['status' => 'confirmed']))
            ->assertOk()
            ->assertSee('Tidak ada pesanan pada filter ini')
            ->assertSee('Longgarkan filter');
    }

    public function test_skrip_pencarian_dimuat_dan_membatasi_tiga_pencarian_terakhir(): void
    {
        $layout = (string) File::get(resource_path('views/catalog/layout.blade.php'));
        $this->assertStringContainsString('js/berkah-search.js', $layout);

        $skrip = (string) File::get(public_path('js/berkah-search.js'));
        $this->assertStringContainsString('bk-search-recent:', $skrip);
        // Kotak kosong bukan saran: panel tidak boleh dibuka hanya untuk
        // memberi tahu bahwa pengguna belum mengetik apa pun.
        $this->assertStringNotContainsString('judul(\'Mulai mengetik untuk melihat saran\')', $skrip);
        $this->assertMatchesRegularExpression('/MAKS_TERAKHIR = 3;/', $skrip);
        $this->assertStringContainsString("input.setAttribute('role', 'combobox')", $skrip);
        // Teks saran tidak boleh dimasukkan sebagai HTML (komentar boleh
        // menyebut namanya; yang diperiksa adalah penugasannya).
        $this->assertStringNotContainsString('.innerHTML', $skrip);
    }
}
