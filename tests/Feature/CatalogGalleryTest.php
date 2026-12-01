<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Galeri foto papan: beberapa foto per item, foto yang terikat ke satu warna,
 * pratinjau saat kursor berhenti di swatch, dan harga "mulai" di hero.
 *
 * Tes ini menjaga tiga hal yang mudah rusak tanpa terlihat:
 *   1. Foto warna lain tidak boleh tampil saat warna lain dipilih.
 *   2. Bila galeri kosong, papan lama tetap memakai foto lamanya (tidak ada
 *      kartu kosong hanya karena fitur baru).
 *   3. Angka "Mulai Rp …" di hero berasal dari katalog, bukan ditulis tangan.
 */
class CatalogGalleryTest extends TestCase
{
    private function baca(string $relatif): string
    {
        $jalur = base_path($relatif);
        $this->assertTrue(is_file($jalur), $relatif.' harus ada');

        return (string) file_get_contents($jalur);
    }

    public function test_migrasi_galeri_memuat_kolom_dan_indeks_yang_dipakai(): void
    {
        $migrasi = $this->baca('database/migrations/2026_11_22_000028_create_rental_product_images.php');

        $this->assertStringContainsString("Schema::create('rental_product_images'", $migrasi);
        $this->assertStringContainsString("foreignId('rental_product_id')->constrained('rental_products')->cascadeOnDelete()", $migrasi);
        $this->assertStringContainsString("foreignId('rental_product_variant_id')->nullable()", $migrasi);
        $this->assertStringContainsString("\$table->string('path')", $migrasi);
        $this->assertStringContainsString("\$table->string('alt', 160)->nullable()", $migrasi);
        $this->assertStringContainsString("\$table->unsignedSmallInteger('sort_order')", $migrasi);
        $this->assertStringContainsString("index(['rental_product_id', 'sort_order'])", $migrasi);
        $this->assertStringContainsString("index(['rental_product_variant_id', 'sort_order'])", $migrasi);
    }

    public function test_model_mengurutkan_galeri_dan_mendahulukan_foto_warna(): void
    {
        $model = $this->baca('app/Models/RentalProduct.php');

        $this->assertStringContainsString('public function images(): HasMany', $model);
        $this->assertStringContainsString("hasMany(RentalProductImage::class)->orderBy('sort_order')->orderBy('id')", $model);
        $this->assertStringContainsString('public function photosFor(', $model);
        $this->assertStringContainsString('public function coverPath(', $model);
        // Foto khusus warna harus diperiksa sebelum foto umum.
        $this->assertMatchesRegularExpression('/\$khusus = \$photos->first\(/', $model);
        $this->assertMatchesRegularExpression('/if \(\$khusus\) return \$khusus->path;/', $model);
        // coverPath dipakai previewImagePath, jadi papan lama tidak berubah perilaku.
        $this->assertMatchesRegularExpression('/return \$this->coverPath\(\$variant\);/', $model);
    }

    public function test_controller_menerima_banyak_foto_dan_menjaga_batasnya(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalCatalogController.php');

        $this->assertStringContainsString("public function photoStore(Request \$request, RentalProduct \$product)", $controller);
        $this->assertStringContainsString("'photos' => ['required', 'array', 'min:1', 'max:8']", $controller);
        $this->assertStringContainsString("'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']", $controller);
        $this->assertStringContainsString("'alt' => ['nullable', 'string', 'max:160']", $controller);
        $this->assertStringContainsString("->store('catalog/photos', 'public')", $controller);
        $this->assertStringContainsString("RentalProductImage::create([", $controller);
        // "Jadikan utama" menggeser nomor urut, bukan menyimpan angka negatif.
        $this->assertStringContainsString("->increment('sort_order')", $controller);
        $this->assertStringContainsString("\$locked->update(['sort_order' => 0]);", $controller);
        // Berkas hanya dibuang bila tidak dipakai foto lain.
        $this->assertStringContainsString("str_starts_with(\$path, 'catalog/photos/') && ! RentalProductImage::where('path', \$path)->exists()", $controller);
        // Penghapusan papan ikut membersihkan berkas galeri.
        $this->assertStringContainsString("foreach (\$locked->images()->get() as \$photo)", $controller);
        $this->assertStringContainsString('rental.catalog.photo.create', $controller);
        // Menghapus warna ikut membersihkan berkas foto galeri miliknya.
        $this->assertStringContainsString("RentalProductImage::where('rental_product_variant_id', \$variant->id)->pluck('path')->all()", $controller);
        // Warna baru bisa dibuat sekaligus dengan fotonya, tanpa pindah bagian.
        $this->assertStringContainsString("'new_variant_name' => ['nullable', 'string', 'max:60']", $controller);
        $this->assertStringContainsString('$product->variants()->create([', $controller);
        $this->assertStringContainsString("'name' => \$namaWarnaBaru", $controller);
        $this->assertStringContainsString("Pilih warna yang sudah ada, atau isi warna baru — tidak keduanya.", $controller);
        $this->assertStringContainsString("Papan ini sudah punya warna bernama ", $controller);
    }

    public function test_panel_admin_bisa_membuat_warna_baru_saat_mengunggah_foto(): void
    {
        $admin = $this->baca('resources/views/catalog/admin.blade.php');

        $this->assertStringContainsString('name="photos[]"', $admin);
        $this->assertStringContainsString('multiple', $admin);
        $this->assertStringContainsString('name="new_variant_name"', $admin);
        $this->assertStringContainsString('name="new_variant_color"', $admin);
        $this->assertStringContainsString('name="new_variant_stock"', $admin);
        $this->assertStringContainsString("route('admin.catalog.photos.store', \$product)", $admin);
        $this->assertStringContainsString("route('admin.catalog.photos.update', \$photo)", $admin);
        $this->assertStringContainsString("route('admin.catalog.photos.destroy', \$photo)", $admin);
        // Setiap formulir unggah wajib punya token CSRF.
        $this->assertStringContainsString('@csrf', $admin);
    }

    public function test_rute_galeri_terdaftar_dengan_metode_yang_benar(): void
    {
        $rute = $this->baca('routes/web.php');

        $this->assertStringContainsString("Route::post('/katalog/{product}/foto', [RentalCatalogController::class, 'photoStore'])->name('catalog.photos.store');", $rute);
        $this->assertStringContainsString("Route::put('/katalog/foto/{photo}', [RentalCatalogController::class, 'photoUpdate'])->name('catalog.photos.update');", $rute);
        $this->assertStringContainsString("Route::delete('/katalog/foto/{photo}', [RentalCatalogController::class, 'photoDestroy'])->name('catalog.photos.destroy');", $rute);
    }

    public function test_halaman_detail_menampilkan_deretan_foto_yang_bisa_diklik(): void
    {
        $galeri = $this->baca('resources/views/catalog/_gallery.blade.php');
        $detail = $this->baca('resources/views/catalog/show.blade.php');

        $this->assertStringContainsString("@include('catalog._gallery'", $detail);
        $this->assertStringContainsString('data-bk-gallery', $galeri);
        $this->assertStringContainsString('data-bk-photo', $galeri);
        $this->assertStringContainsString('data-photo-variant=', $galeri);
        $this->assertStringContainsString('data-photo-src=', $galeri);
        $this->assertStringContainsString('data-bk-preview-img', $galeri);
        // Tombol kecil wajib bertipe button dan punya ukuran gambar sendiri.
        $this->assertStringContainsString('type="button"', $galeri);
        $this->assertStringContainsString('width="96" height="96"', $galeri);
        $this->assertStringContainsString('aria-current=', $galeri);
        $this->assertStringContainsString('role="group"', $galeri);
        // Foto umum tidak diberi label warna.
        $this->assertStringContainsString('$fotoWarna = $namaWarnaFoto($photo);', $galeri);
        $this->assertStringNotContainsString('href="#"', $galeri);
    }

    public function test_kartu_katalog_dan_keranjang_memakai_foto_warna(): void
    {
        $kartu = $this->baca('resources/views/catalog/index.blade.php');
        $keranjang = $this->baca('resources/views/catalog/cart.blade.php');
        $picker = $this->baca('resources/views/catalog/_variant_picker.blade.php');

        $this->assertStringContainsString('$cardImage = $product->coverPath($cardVariant);', $kartu);
        $this->assertStringContainsString('$imagePath = $product ? $product->coverPath($variant) : null;', $keranjang);
        $this->assertStringContainsString('data-variant-cover=', $picker);
        $this->assertStringContainsString('data-variant-alt="Contoh {{ $product->name }} warna {{ $variant->name }}"', $picker);
        // Foto papan lama tetap jadi cadangan saat galeri belum ada.
        $this->assertStringContainsString("data-variant-image=\"{{ \$variant->image_path ? asset('storage/'.\$variant->image_path) : '' }}\"", $picker);
    }

    public function test_harga_mulai_di_hero_dihitung_dari_katalog(): void
    {
        $kartu = $this->baca('resources/views/catalog/index.blade.php');
        $controller = $this->baca('app/Http/Controllers/RentalCatalogController.php');

        $this->assertStringContainsString('@if($mulaiDari)<span class="bk-hero-price">Mulai <b>Rp {{ number_format($mulaiDari[\'harga\'], 0, \',\', \'.\') }}</b> per {{ $mulaiDari[\'unit\'] }}</span>@endif', $kartu);
        $this->assertStringContainsString('@if($mulaiDari)', $kartu);
        // Angka tidak boleh ditulis tangan di hero.
        $this->assertStringNotContainsString('Rp 150.000', $kartu);
        $this->assertStringContainsString("->where('base_price', '>', 0)", $controller);
        $this->assertStringContainsString("->orderBy('base_price')->orderBy('id')", $controller);
        // Katalog kosong → tidak ada angka sama sekali (null), bukan nol.
        $this->assertStringContainsString('$mulaiDari = $termurah ? [', $controller);
        $this->assertStringContainsString('] : null;', $controller);
        /*
         * Nama papan termurah TIDAK boleh tampil di hero: daftar di bawahnya
         * sudah disaring per tanggal, sedangkan hero berada di luar penyaringan
         * itu. Dulu nama papan yang penuh pada tanggal terpilih bocor lewat
         * baris ini dan menggagalkan RentalDateFilteringTest.
         */
        $this->assertStringNotContainsString("\$mulaiDari['nama']", $kartu);
        $this->assertStringNotContainsString("'nama' => \$termurah->name", $controller);
    }

    public function test_css_galeri_dan_pratinjau_menjaga_kerapatan(): void
    {
        $css = $this->baca('public/css/berkah-experience.css');
        $admin = $this->baca('public/css/berkah-admin.css');

        $this->assertStringContainsString('.bk-gallery__strip {', $css);
        $this->assertStringContainsString('.bk-gallery__thumb[hidden] { display: none; }', $css);
        // Sasaran sentuh foto kecil jauh di atas 44 px.
        $this->assertMatchesRegularExpression('/\.bk-gallery__thumb \{[^}]*width: 88px;[^}]*height: 88px;/s', $css);
        $this->assertStringContainsString('.bk-gallery__thumb:focus-visible { outline: 3px solid #bc5b75;', $css);
        $this->assertStringContainsString('.bk-hero-price {', $css);
        $this->assertStringContainsString('html[data-theme="dark"] .bk-gallery__thumb {', $css);
        $this->assertStringContainsString('.adm-photo-card {', $admin);
        $this->assertStringContainsString('.adm-inline-check {', $admin);
    }

    public function test_skrip_varian_mengganti_foto_tanpa_mengubah_pilihan(): void
    {
        $js = $this->baca('public/js/berkah-variants.js');

        // Pratinjau hanya di peramban bermouse.
        $this->assertStringContainsString("window.matchMedia('(hover: hover) and (pointer: fine)').matches", $js);
        $this->assertStringContainsString("picker.addEventListener('mouseover'", $js);
        $this->assertStringContainsString("picker.addEventListener('mouseleave', pulihkan)", $js);
        $this->assertStringContainsString("picker.addEventListener('focusin'", $js);
        // Foto yang tampil mengikuti keputusan server.
        $this->assertStringContainsString("button.getAttribute('data-variant-cover')", $js);
        $this->assertStringContainsString("photo.getAttribute('data-photo-src')", $js);
        $this->assertStringContainsString('photo.hidden = !(pemilik === \'\' || pemilik === String(id));', $js);
        $this->assertStringContainsString("other.setAttribute('aria-current', pilih ? 'true' : 'false')", $js);
        // Pratinjau tidak boleh mengubah nilai formulir.
        $this->assertStringNotContainsString('hidden.value = id;', substr($js, strpos($js, 'function pratinjau'), 400));
        // Tanpa jQuery dan tanpa innerHTML.
        $this->assertStringNotContainsString('jQuery', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
    }
}
