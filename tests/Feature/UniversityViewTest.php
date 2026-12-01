<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman universitas & tarif.
 *
 * Halaman ini menentukan ongkos antar dan jemput yang dibayar pelanggan, jadi
 * yang diuji adalah hal-hal yang membuat tarif sulit salah: angka pemakaian
 * yang jujur, ringkasan tarif terendah/tertinggi, penyaring + pengurutan daftar
 * kampus, dan perbandingan tarif sebelum → sesudah di formulir ubah.
 */
class UniversityViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/rental/universities.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/RentalUniversityController.php'));
    }

    private function skripAdmin(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    /** Angka pemakaian dibaca dari salinan nama di unit pesanan.
     *
     *  Universitas boleh diganti nama atau dihapus, sedangkan unit pesanan
     *  menyimpan nama & tarifnya sendiri. Karena itu angka di kartu menjawab
     *  "berapa pesanan memakai nama ini" — bukan "berapa pesanan memakai baris
     *  ini". Salinan yang salah akan membuat admin mengira tarifnya tidak
     *  pernah dipakai.
     */
    public function test_pemakaian_dihitung_dari_salinan_nama_di_unit_pesanan(): void
    {
        $pengendali = $this->pengendali();

        $this->assertStringContainsString("selectRaw('delivery_university as nama, COUNT(*) as jumlah')", $pengendali);
        $this->assertStringContainsString("selectRaw('return_university as nama, COUNT(*) as jumlah')", $pengendali);

        // Alias kolom: `pluck()` menyusun daftar kolomnya sendiri sehingga hasil
        // berbeda antara MySQL dan SQLite; `get()` + `mapWithKeys` tidak.
        $this->assertStringContainsString('->get()', $pengendali);
        $this->assertStringContainsString('mapWithKeys', $pengendali);
        $this->assertStringNotContainsString("->pluck('jumlah', 'nama')", $pengendali);

        $halaman = $this->halaman();
        $this->assertStringContainsString('$antar[$university->name] ?? 0', $halaman);
        $this->assertStringContainsString('$jemput[$university->name] ?? 0', $halaman);
        $this->assertStringContainsString('Belum ada pesanan dengan nama ini.', $halaman);
    }

    public function test_ringkasan_tarif_dihitung_dari_data_dan_nol_berarti_gratis(): void
    {
        $halaman = $this->halaman();

        foreach (["min('delivery_fee')", "max('delivery_fee')", "min('collection_fee')", "max('collection_fee')"] as $potongan) {
            $this->assertStringContainsString($potongan, $halaman, 'Ringkasan tarif kehilangan '.$potongan.'.');
        }

        // Tarif 0 adalah "gratis", bukan "Rp 0" — dan itu satu tempat saja.
        $this->assertStringContainsString("(int) \$angka === 0 ? 'Gratis'", $halaman);

        // Kampus yang paling sering dipakai ditandai, supaya kelihatan tarif
        // mana yang paling menentukan pendapatan ongkos.
        $this->assertStringContainsString('sortByDesc($totalPemakaian)', $halaman);
        $this->assertStringContainsString('Paling sering dipakai', $halaman);
        $this->assertStringContainsString('$kelasStatus = ', $halaman);
    }

    public function test_daftar_bisa_disaring_dan_diurutkan_tanpa_memuat_ulang(): void
    {
        $halaman = $this->halaman();
        $skrip = $this->skripAdmin();

        foreach (['data-adm-uni-list', 'data-adm-uni-filter', 'data-adm-uni-sort', 'data-adm-uni-count', 'data-adm-uni-none'] as $penanda) {
            $this->assertStringContainsString($penanda, $halaman, 'Penanda '.$penanda.' hilang dari halaman.');
        }

        // Kartu membawa angkanya sendiri supaya pengurutan tidak perlu memuat
        // ulang halaman.
        foreach (['data-adm-antar', 'data-adm-jemput', 'data-adm-pakai', 'data-adm-nama'] as $penanda) {
            $this->assertStringContainsString($penanda.'=', $halaman, 'Atribut '.$penanda.' hilang dari kartu.');
        }

        $this->assertStringContainsString('function uniList(', $skrip);

        // Mengurutkan memindahkan simpul yang sudah ada; membuat ulang kartu
        // akan mengosongkan isian yang sedang diketik admin.
        $this->assertStringContainsString('list.appendChild(kartuIni);', $skrip);
        $this->assertStringContainsString("var mode = urut ? urut.value : 'nama';", $skrip);
    }

    public function test_tarif_terbaca_saat_mengetik_dan_dibandingkan_sebelum_disimpan(): void
    {
        $halaman = $this->halaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-rupiah-input', $halaman);
        $this->assertStringContainsString('data-adm-rupiah>', $halaman);
        $this->assertStringContainsString('data-adm-uni-diff', $halaman);
        $this->assertStringContainsString('aria-live="polite"', $halaman);

        $this->assertStringContainsString('function rupiahPreview(', $skrip);
        $this->assertStringContainsString('function uniDiff(', $skrip);
        $this->assertStringContainsString("target.textContent = nilai === 0 ? 'Gratis — tanpa ongkos.'", $skrip);
        $this->assertStringContainsString('data-adm-awal-antar', $halaman);
        $this->assertStringContainsString("form.getAttribute('data-adm-awal-antar')", $skrip);

        // Tarif lama dicoret dan tarif baru ditandai — kelasnya harus ada.
        $gaya = $this->gayaAdmin();
        foreach (['.adm-diff__lama', '.adm-diff__baru', '.adm-diff__tetap'] as $kelas) {
            $this->assertStringContainsString($kelas, $gaya, 'Kelas '.$kelas.' tidak punya aturan gaya.');
        }
        $this->assertStringContainsString('text-decoration: line-through', $gaya);

        // "Kembalikan isian" juga memulihkan perbandingan; acara reset berjalan
        // sebelum nilai dipulihkan, jadi pemeriksaan diulang setelahnya.
        $this->assertStringContainsString("on(form, 'reset', function () {", $skrip);
        $this->assertStringContainsString('window.setTimeout(periksa, 0);', $skrip);
        $this->assertStringContainsString('type="reset"', $halaman);
    }

    public function test_formulir_dilipat_dan_penghapusan_tetap_dua_langkah(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString('@if($bukaFormulir) open @endif', $halaman);
        $this->assertStringContainsString('$bukaFormulir = $universities->isEmpty() || $errors->any();', $halaman);
        $this->assertStringContainsString('<summary class="adm-summary-inline">', $halaman);
        $this->assertStringContainsString('role="heading" aria-level="2"', $halaman);

        // Hapus universitas tetap lewat partial bersama (dua langkah, tanpa
        // confirm bawaan peramban) dan menjelaskan apa yang tidak berubah.
        $this->assertStringContainsString("layouts.component.admin._delete_form", $halaman);
        $this->assertStringContainsString('Pesanan lama tetap memakai tarif yang tersimpan', $halaman);

        // Status nonaktif menjelaskan akibatnya, bukan hanya memberi lencana.
        $this->assertStringContainsString('Tidak muncul di checkout; pesanan lama tetap memakai tarif tersimpan.', $halaman);
    }
}
