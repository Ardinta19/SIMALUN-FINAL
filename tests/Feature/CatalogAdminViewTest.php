<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman kelola katalog (admin).
 *
 * Daftar papan bisa panjang, jadi saringan di halaman ini dikerjakan server:
 * kata kunci, kategori, dan status ikut ke query string dan bertahan saat
 * berpindah halaman. Yang diuji adalah hal-hal yang paling mudah salah dan
 * paling mahal akibatnya: papan yang aktif tapi tidak muncul di katalog
 * publik, angka stok yang tidak sesuai warna, dan harga paket yang tidak
 * terbaca ulang sebelum disimpan.
 */
class CatalogAdminViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/catalog/admin.blade.php'));
    }

    private function bidang(): string
    {
        return (string) File::get(resource_path('views/catalog/product-fields.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/RentalCatalogController.php'));
    }

    private function skripAdmin(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    /** Saringan harus di server: daftar berhalaman 20 baris.
     *
     *  Menyaring di peramban hanya menyaring 20 baris yang sedang tampil, jadi
     *  papan ke-21 tidak akan pernah ditemukan meski cocok dengan kata kunci.
     */
    public function test_saringan_dikerjakan_server_dan_bertahan_saat_pindah_halaman(): void
    {
        $pengendali = $this->pengendali();

        $this->assertStringContainsString('public function admin(Request $request)', $pengendali);
        $this->assertStringContainsString("'q' => ['nullable', 'string', 'max:160']", $pengendali);
        $this->assertStringContainsString("'category' => ['nullable', 'integer', 'min:1']", $pengendali);
        $this->assertStringContainsString("'status' => ['nullable', 'in:aktif,nonaktif']", $pengendali);
        $this->assertStringContainsString('paginate(20)', $pengendali);
        $this->assertStringContainsString('withQueryString()', $pengendali);
        $this->assertStringContainsString("'kataKunci' =>", $pengendali);
        $this->assertStringContainsString("'ringkasan' =>", $pengendali);
        $this->assertStringContainsString("whereNull('image_path')", $pengendali);
        $this->assertStringContainsString('products_count', $pengendali);

        $halaman = $this->halaman();
        $this->assertStringContainsString('method="get"', $halaman);
        $this->assertStringContainsString('role="search"', $halaman);
        $this->assertStringContainsString('name="q"', $halaman);
        $this->assertStringContainsString('name="category"', $halaman);
        $this->assertStringContainsString('name="status"', $halaman);
        $this->assertStringContainsString('route(\'admin.catalog.index\')', $halaman);
        $this->assertStringContainsString('->links()', $halaman);
    }

    /** Stok yang ditampilkan harus stok yang benar-benar dipakai checkout. */
    public function test_stok_yang_ditampilkan_adalah_stok_yang_berlaku(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString('$stokBerlaku', $halaman);
        $this->assertStringContainsString("variants->where('is_active', true)", $halaman);
        $this->assertStringContainsString("'dariWarna' =>", $halaman);
        $this->assertStringContainsString('jumlah stok', $halaman);
    }

    /** Harga dasar dan harga paket harus terbaca ulang sebelum disimpan. */
    public function test_harga_dan_paket_mempunyai_pratinjau_angka(): void
    {
        $bidang = $this->bidang();
        $halaman = $this->halaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-harga-input', $bidang);
        $this->assertStringContainsString('data-adm-harga-preview', $bidang);
        $this->assertStringContainsString('data-adm-harga-satuan', $bidang);

        // Pratinjau awal ditulis server supaya tetap benar tanpa JavaScript.
        $this->assertStringContainsString('$hargaTeks', $bidang);
        $this->assertStringContainsString("'Rp '.number_format", $bidang);

        $this->assertStringContainsString('data-adm-per-hari', $halaman);
        $this->assertStringContainsString('setara', $halaman);

        $this->assertStringContainsString('function productHarga(', $skrip);
        $this->assertStringContainsString('function paketPerHari(', $skrip);
        $this->assertStringContainsString('productHarga(area)', $skrip);
        $this->assertStringContainsString('paketPerHari(area)', $skrip);
        $this->assertStringContainsString('Math.round(nilaiHarga / nilaiHari)', $skrip);
    }

    /** Foto dan warna: yang dipilih harus terlihat sebelum disimpan. */
    public function test_foto_dan_warna_dipratinjau_tanpa_mengunggah(): void
    {
        $bidang = $this->bidang();
        $halaman = $this->halaman();
        $skrip = $this->skripAdmin();
        $gaya = $this->gayaAdmin();

        $this->assertStringContainsString('data-adm-photo-input', $bidang);
        $this->assertStringContainsString('data-adm-photo-preview', $bidang);
        $this->assertStringContainsString('data-adm-swatch-input', $halaman);
        $this->assertStringContainsString('data-adm-swatch', $halaman);

        $this->assertStringContainsString('function productPhoto(', $skrip);
        $this->assertStringContainsString('function variantSwatch(', $skrip);
        $this->assertStringContainsString('createObjectURL', $skrip);
        $this->assertStringContainsString('revokeObjectURL', $skrip);

        $this->assertStringContainsString('.adm-photo-preview {', $gaya);
        $this->assertStringContainsString('.adm-prod__thumb {', $gaya);
        $this->assertStringContainsString('.adm-prod__kosong {', $gaya);
        $this->assertMatchesRegularExpression(
            '/\.adm-app :is\([^)]*\.adm-photo-preview[^)]*\)\[hidden\] \{ display: none !important; \}/',
            $gaya,
            'Pratinjau foto harus benar-benar hilang saat kosong.'
        );
    }

    /** Kemampuan lama tidak boleh hilang saat tampilan dirombak. */
    public function test_kemampuan_lama_tetap_utuh(): void
    {
        $halaman = $this->halaman();
        $bidang = $this->bidang();

        // Formulir tambah/ubah papan: nama field tidak boleh berubah.
        $this->assertStringContainsString('name="name"', $bidang);
        $this->assertStringContainsString('name="base_price"', $bidang);
        $this->assertStringContainsString('name="rental_category_id"', $bidang);
        $this->assertStringContainsString('name="stock"', $bidang);

        // Foto lama tetap terlihat di bingkainya.
        $this->assertStringContainsString('admin-photo', $halaman);
        $this->assertStringContainsString('Belum ada foto', $halaman);
        $this->assertStringContainsString('Foto {{ $product->name }}', $halaman);

        // Peringatan penyimpanan foto dan hapus warna dua langkah tetap ada.
        $this->assertStringContainsString('PublicMedia::tautanSiap', $halaman);
        $this->assertStringContainsString('data-variant-delete', $halaman);
        $this->assertStringContainsString('showConfirmModal', $halaman);
        $this->assertStringContainsString('Warna &amp; foto (varian)', $halaman);
        $this->assertStringContainsString("route('admin.catalog.variants.store', \$product)", $halaman);
        $this->assertStringContainsString('blocked', $halaman);
        $this->assertStringNotContainsString('confirm(', $halaman);

        // Struktur kerangka admin yang dipakai tes lain.
        $this->assertStringContainsString('data-adm-count', $halaman);
        $this->assertStringContainsString('data-adm-reveal', $halaman);
        $this->assertStringContainsString('aria-live', $halaman);
    }

    /** Keadaan kosong dan tanpa hasil saringan tidak boleh tertukar. */
    public function test_keadaan_kosong_dibedakan_dari_tanpa_hasil(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString('$adaFilter', $halaman);
        $this->assertStringContainsString('Tidak ada papan yang cocok', $halaman);
        $this->assertStringContainsString('Belum ada papan', $halaman);
        $this->assertStringContainsString('Hapus filter', $halaman);
        $this->assertStringContainsString('adm-kategori-kosong', $halaman);
        $this->assertStringContainsString('kategori kosong tidak muncul di katalog publik', $halaman);
        $this->assertStringContainsString('kategoriKosong', $halaman);
    }

    /** Prinjau statis harus memuat penanda yang sama dengan halaman asli. */
    public function test_pratinjau_memuat_penanda_yang_sama(): void
    {
        $pratinjau = (string) File::get(base_path('docs/preview/admin-katalog-isi.html'));
        $kosong = (string) File::get(base_path('docs/preview/admin-katalog-kosong-isi.html'));

        foreach (['data-adm-harga-input', 'data-adm-harga-preview', 'data-adm-harga-satuan',
            'data-adm-photo-input', 'data-adm-photo-preview', 'data-adm-swatch-input',
            'data-adm-swatch', 'data-adm-per-hari', 'data-adm-paket-form', 'data-adm-produk',
            'data-adm-count', 'data-adm-reveal'] as $penanda) {
            $this->assertStringContainsString($penanda, $pratinjau, 'Pratinjau kehilangan '.$penanda);
        }

        $this->assertStringContainsString('adm-prod__thumb', $pratinjau);
        $this->assertStringContainsString('adm-prod__kosong', $pratinjau);
        $this->assertStringContainsString('Tambah warna baru', $pratinjau);
        $this->assertStringContainsString('Paket durasi', $pratinjau);

        $this->assertStringContainsString('Belum ada papan', $kosong);
        $this->assertStringContainsString('data-adm-harga-preview', $kosong);
    }
}
