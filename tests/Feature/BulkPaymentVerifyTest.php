<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Verifikasi bukti bayar berkelompok.
 *
 * Dulu delapan bukti = delapan kali buka halaman detail dan delapan formulir.
 * Sekarang ada panel centang di daftar pesanan. Yang dijaga tes ini bukan
 * tampilannya, melainkan janji yang lebih penting: **satu bukti gagal tidak
 * membatalkan yang lain**, dan aturan verifikasinya tetap SATU — tombol
 * tunggal dan tombol berkelompok memakai fungsi yang sama.
 */
class BulkPaymentVerifyTest extends TestCase
{
    private function controller(): string
    {
        return (string) file_get_contents(app_path('Http/Controllers/RentalPaymentController.php'));
    }

    public function test_rute_berkelompok_tidak_bertabrakan_dengan_rute_berparameter(): void
    {
        $rute = (string) file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("'rental.payment.verify-many'", $rute);
        $this->assertStringContainsString("'rental.payment.verify'", $rute);

        // Didaftarkan lebih dulu supaya "verifikasi-banyak" tidak pernah
        // dicocokkan sebagai id pembayaran oleh rute berparameter.
        $this->assertLessThan(
            strpos($rute, "'rental.payment.verify'"),
            strpos($rute, "'rental.payment.verify-many'"),
            'Rute berkelompok harus didaftarkan sebelum rute berparameter.'
        );

        // Tetap di dalam grup admin: tidak ada pintu verifikasi untuk pelanggan.
        $awalAdmin = strpos($rute, "Route::middleware('role:admin')");
        $this->assertGreaterThan($awalAdmin, strpos($rute, "'rental.payment.verify-many'"));
    }

    public function test_satu_aturan_verifikasi_untuk_dua_pintu(): void
    {
        $kode = $this->controller();

        $this->assertStringContainsString('private function verifyOne(', $kode);

        // Pencatatan kas dan notifikasi verifikasi hanya ada di dalam verifyOne,
        // bukan disalin ke verifyMany(). (Pencatatan pengeluaran pada refund
        // adalah urusan lain dan tidak dihitung.)
        preg_match('/private function verifyOne\(Request \$request, RentalPayment \$payment\): void.*?\n    \}/s', $kode, $satu);
        $this->assertNotEmpty($satu, 'Metode verifyOne() hilang.');
        $this->assertSame(1, substr_count($satu[0], 'FinanceEntry::create('));
        $this->assertStringContainsString("'Pembayaran diverifikasi'", $satu[0]);

        // Tombol tunggal memakai fungsi yang sama dengan tombol berkelompok.
        preg_match('/public function verify\(Request \$request, RentalPayment \$payment\).*?\n    \}/s', $kode, $cocok);
        $this->assertNotEmpty($cocok, 'Metode verify() hilang.');
        $this->assertStringContainsString('$this->verifyOne($request, $payment);', $cocok[0]);
    }

    public function test_berkelompok_tidak_semua_atau_tidak_sama_sekali(): void
    {
        $kode = $this->controller();

        preg_match('/public function verifyMany\(Request \$request\).*?\n    \}/s', $kode, $cocok);
        $this->assertNotEmpty($cocok, 'Metode verifyMany() hilang.');
        $many = $cocok[0];

        // Satu per satu, dengan penanganan galat per baris.
        $this->assertStringContainsString('foreach ($diminta as $id)', $many);
        $this->assertStringContainsString('catch (ValidationException $galat)', $many);
        $this->assertStringContainsString('$berhasil += 1;', $many);

        // Yang dilewati disebut namanya beserta alasannya.
        $this->assertStringContainsString('Dilewati: ', $many);
        $this->assertStringContainsString('$dilewati[] =', $many);

        // Batas kiriman: cegah satu permintaan memproses ratusan baris.
        $this->assertStringContainsString("'max:50'", $many);
        $this->assertStringContainsString("'min:1'", $many);

        // Memo angka antrean dibuang setelah verifikasi, supaya halaman yang
        // dirender sesudahnya tidak memakai angka lama.
        $this->assertStringContainsString('AdminQueues::forget()', $kode);

        // Rincian hasil bertahan di halaman, bukan hanya di toast yang hilang
        // sendiri: admin perlu membaca nama baris yang dilewati.
        $this->assertStringContainsString("with('bulk_verifikasi', \$rincian)", $kode);

        // Tidak ada nomor baris yang menghentikan seluruh proses.
        $this->assertStringNotContainsString('? 0 :', $many);
    }

    public function test_panel_centang_di_daftar_pesanan(): void
    {
        $partial = (string) file_get_contents(resource_path('views/rental/_payment_bulk.blade.php'));

        $this->assertStringContainsString("route('admin.rental.payment.verify-many')", $partial);
        $this->assertStringContainsString('name="payments[]"', $partial);
        $this->assertStringContainsString('@csrf', $partial);
        $this->assertSame(1, substr_count($partial, '<form'), 'Panel ini satu form; jangan digabung dengan form lain.');

        // Pola pilihan yang sama dengan lembar pengembalian.
        $this->assertStringContainsString('data-adm-pick', $partial);
        $this->assertStringContainsString('data-adm-pick-noun="bukti"', $partial);
        $this->assertStringContainsString('data-adm-pick-count', $partial);
        $this->assertStringContainsString('data-adm-pick-submit', $partial);
        $this->assertStringContainsString('Pilih semua', $partial);

        // Baris yang pasti gagal tidak bisa dicentang, dan alasannya tertulis.
        $this->assertStringContainsString('@if(! $bisa) disabled @endif', $partial);
        $this->assertStringContainsString('Nominal melebihi sisa tagihan', $partial);
        $this->assertStringContainsString('Ongkos belum disetujui', $partial);

        // Rincian hasil bertahan setelah kiriman.
        $this->assertStringContainsString("session('bulk_verifikasi')", $partial);
        $this->assertStringContainsString('Hasil verifikasi terakhir', $partial);

        // Sisa tagihan memakai angka yang sama dengan rumus verifikasi.
        $this->assertStringContainsString('$terverifikasiUnit[$unit->id]', $partial);
        $this->assertStringContainsString('$unit?->payableAmount()', $partial);

        $daftar = (string) file_get_contents(resource_path('views/rental/admin.blade.php'));
        $this->assertStringContainsString("@include('rental._payment_bulk')", $daftar);
    }

    public function test_skrip_pilihan_menerima_satuan_dan_mengabaikan_yang_dinonaktifkan(): void
    {
        $js = (string) file_get_contents(public_path('js/berkah-admin.js'));

        // Dulu hanya `name="units[]"`; sekarang jenisnya, supaya panel bukti
        // bayar (`payments[]`) memakai fungsi yang sama.
        $this->assertStringContainsString('input[type="checkbox"]:not([disabled])', $js);
        $this->assertStringContainsString("form.getAttribute('data-adm-pick-noun') || 'papan'", $js);
        $this->assertStringContainsString("dipilih + ' ' + satuan + ' dipilih'", $js);
    }

    public function test_kolom_validasi_baru_punya_label_indonesia(): void
    {
        $lang = (string) file_get_contents(base_path('lang/id/validation.php'));

        $this->assertStringContainsString("'payments' => 'daftar bukti pembayaran'", $lang);
        $this->assertStringContainsString("'payments.*' => 'bukti pembayaran'", $lang);
    }
}
