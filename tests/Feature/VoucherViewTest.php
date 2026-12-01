<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman voucher sewa.
 *
 * Yang diuji di sini adalah janji-janji yang paling mudah hilang saat berkas
 * disunting: keadaan voucher yang diturunkan dari data (bukan hanya
 * `is_active`), formulir yang boleh dilipat tetapi tidak pernah menyembunyikan
 * galat, penyaring di peramban, dan kolom nilai yang mengikuti jenis potongan.
 */
class VoucherViewTest extends TestCase
{
    private function isiHalaman(): string
    {
        return (string) File::get(resource_path('views/rental/vouchers.blade.php'));
    }

    private function skripAdmin(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    /** Lencana tidak boleh hanya membaca `is_active` lagi.
     *
     *  Dulu voucher yang masa berlakunya lewat atau kuotanya penuh tetap
     *  tertulis "Aktif" — admin mengira kode itu masih dipakai pelanggan.
     */
    public function test_lencana_voucher_diturunkan_dari_data_bukan_hanya_is_active(): void
    {
        $view = $this->isiHalaman();

        foreach (['Aktif', 'Nonaktif', 'Belum mulai', 'Kedaluwarsa', 'Kuota habis'] as $label) {
            $this->assertStringContainsString("'label' => '".$label."'", $view, 'Keadaan "'.$label.'" hilang dari lencana voucher.');
        }

        // Urutan pemeriksaan harus sama dengan Voucher::isCurrentlyValid():
        // nonaktif → belum mulai → kedaluwarsa → kuota. Kalau berbeda, lencana
        // bisa menulis "Kuota habis" untuk kode yang checkout tolak sebagai
        // "kedaluwarsa".
        $this->assertStringContainsString('Voucher::isCurrentlyValid', $view);

        $belumMulai = strpos($view, "'label' => 'Belum mulai'");
        $kedaluwarsa = strpos($view, "'label' => 'Kedaluwarsa'");
        $kuotaHabis = strpos($view, "'label' => 'Kuota habis'");
        $this->assertNotFalse($belumMulai);
        $this->assertNotFalse($kedaluwarsa);
        $this->assertNotFalse($kuotaHabis);
        $this->assertTrue($belumMulai < $kedaluwarsa, 'Pemeriksaan "belum mulai" harus sebelum "kedaluwarsa".');
        $this->assertTrue($kedaluwarsa < $kuotaHabis, 'Pemeriksaan "kedaluwarsa" harus sebelum "kuota habis".');

        // Nama kelas lencana dirakit di @php: pemeriksa gaya admin membaca
        // atribut class apa adanya dan menolak potongan bertanda kurung kurawal.
        $this->assertStringContainsString('$kelasLencana', $view);
        $this->assertStringNotContainsString('class="adm-badge adm-badge--{{', $view);
    }

    public function test_formulir_dilipat_tetapi_terbuka_saat_daftar_kosong_atau_ada_galat(): void
    {
        $view = $this->isiHalaman();

        $this->assertStringContainsString('<details class="adm-card" data-adm-reveal="form" @if($bukaFormulir) open @endif>', $view);
        $this->assertStringContainsString('$bukaFormulir = $vouchers->isEmpty() || $errors->any();', $view);

        // Ringkasan mengikuti gaya lipatan yang sudah ada (sasaran 44 px dari
        // `details.adm-card > summary`, bukan komponen baru).
        $this->assertStringContainsString('<summary class="adm-summary-inline">', $view);
        $this->assertStringContainsString('role="heading" aria-level="2"', $view);
        $this->assertStringNotContainsString('<h2>Buat voucher</h2>', $view, 'Judul formulir tidak boleh berupa <h2> di dalam <summary>.');
        $this->assertStringContainsString('<h2>Daftar voucher</h2>', $view);
    }

    public function test_daftar_voucher_bisa_disaring_di_peramban(): void
    {
        $view = $this->isiHalaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-voucher-filter', $view);
        $this->assertStringContainsString('data-adm-voucher-count', $view);
        $this->assertStringContainsString('data-adm-voucher-none', $view);
        $this->assertStringContainsString('role="status" aria-live="polite"', $view);

        // Kunci pencarian memuat apa yang terbaca di kartu: kode, keterangan,
        // status, cakupan, dan besaran potongan.
        $this->assertStringContainsString('data-adm-cari="{{ Str::lower($voucher->code', $view);
        $this->assertStringContainsString('$voucher->scopeLabel()', $view);
        $this->assertStringContainsString('$voucher->display_value', $view);

        // Penyaring benar-benar menyembunyikan kartu (atribut `hidden` harus
        // menang atas `display` milik kelas komponen).
        $this->assertStringContainsString('kartuIni.hidden = !cocok;', $skrip);
        $this->assertMatchesRegularExpression(
            '/\.adm-app :is\([^)]*\.adm-copy[^)]*\)\[hidden\] \{ display: none !important; \}/',
            $this->gayaAdmin(),
            'Aturan `hidden` harus mencakup tombol salin.'
        );
    }

    public function test_kolom_nilai_mengikuti_jenis_potongan_dan_menghitung_contoh(): void
    {
        $view = $this->isiHalaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-voucher-type', $view);
        $this->assertStringContainsString('data-adm-voucher-value', $view);
        $this->assertStringContainsString('data-adm-percent-only', $view);
        $this->assertStringContainsString('data-adm-voucher-estimate', $view);
        $this->assertStringContainsString('aria-live="polite">Isi nilai untuk melihat contoh potongan.', $view);

        // Persen dibatasi 100 (aturan server), nominal tetap tidak.
        $this->assertStringContainsString("nilai.max = persen ? '100' : '100000000';", $skrip);
        $this->assertStringContainsString("wadah.hidden = !persen;", $skrip);

        // Contoh potongan mengikuti calculateDiscount: batas potongan dipatuhi,
        // dan potongan tidak melebihi tagihan.
        $this->assertStringContainsString('if (batasAngka && potong > batasAngka) potong = batasAngka;', $skrip);
        $this->assertStringContainsString('if (potong > dasar) potong = dasar;', $skrip);

        // Tanpa JavaScript kolom batas persen tetap tampil dan server menjaga.
        $this->assertStringNotContainsString('data-adm-percent-only hidden', $view);
    }

    public function test_kode_bisa_disalin_tanpa_memaksa_dan_voucher_terpakai_tidak_dihapus(): void
    {
        $view = $this->isiHalaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-copy=', $view);
        $this->assertStringContainsString('class="adm-title--code" id="{{ $idKode }}"', $view);
        $this->assertStringContainsString('$idKode = \'kode-voucher-\'.$loop->iteration;', $view);

        // Tombol salin hanya muncul bila peramban bisa menyalin.
        $this->assertStringContainsString('window.isSecureContext', $skrip);
        $this->assertStringContainsString('navigator.clipboard.writeText(teks)', $skrip);

        // Kode dikapitalkan seperti server (`mb_strtoupper`) tanpa kursor melompat.
        $this->assertStringContainsString('input.setSelectionRange(kursor, kursor);', $skrip);

        // Penghapusan dua langkah tetap lewat partial bersama; voucher yang
        // sudah dipakai menjelaskan alasannya, bukan menampilkan tombol.
        $this->assertStringContainsString('_delete_form', $view);
        $this->assertStringContainsString('catatan pemakaiannya tidak boleh hilang', $view);
    }
}
