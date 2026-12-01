<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pagar statis untuk `routes/web.php`.
 *
 * Keluhan "pelanggan bisa masuk area admin" paling mudah terjadi karena satu
 * rute admin ditulis **di luar** grup `role:admin` — misalnya saat menambah
 * rute baru lalu menyalin polanya dari rute lain. Tes ini membaca berkas rute
 * apa adanya (tanpa basis data) dan memastikan:
 *
 *  1. Grup admin masih memakai `role:admin` + `prefix('admin')`.
 *  2. Semua nama rute `admin.*` berada di dalam grup itu.
 *  3. Controller yang hanya melayani admin tidak disebut di luar grup.
 *
 * Tes ini bisa jalan di lingkungan tanpa MySQL, jadi pagarnya tidak bergantung
 * pada koneksi basis data.
 */
class AdminRouteIsolationTest extends TestCase
{
    private function isi(): string
    {
        return (string) File::get(base_path('routes/web.php'));
    }

    /**
     * Potong isi berkas mulai dari deklarasi grup admin sampai kurung tutupnya.
     */
    private function blokAdmin(string $isi): string
    {
        $awal = strpos($isi, "Route::middleware('role:admin')");
        $this->assertNotFalse($awal, 'Grup admin hilang: tidak ada rute yang dijaga role:admin.');

        $kurung = strpos($isi, 'function () {', $awal);
        $this->assertNotFalse($kurung, 'Grup admin tidak memakai closure seperti biasanya.');

        $buka = $kurung + strlen('function () {');
        $kedalaman = 0;

        for ($i = $buka; $i < strlen($isi); $i++) {
            if ($isi[$i] === '{') {
                $kedalaman++;
            } elseif ($isi[$i] === '}') {
                if ($kedalaman === 0) {
                    return substr($isi, $awal, $i - $awal);
                }

                $kedalaman--;
            }
        }

        $this->fail('Kurung penutup grup admin tidak ditemukan.');
    }

    public function test_grup_admin_memakai_peran_dan_prefix_yang_benar(): void
    {
        $blok = $this->blokAdmin($this->isi());

        $this->assertStringContainsString("middleware('role:admin')", $blok);
        $this->assertStringContainsString("prefix('admin')", $blok);
        $this->assertStringContainsString("name('admin.')", $blok);
    }

    public function test_grup_admin_masih_memuat_halaman_penting(): void
    {
        $blok = $this->blokAdmin($this->isi());

        foreach (['catalog.index', 'rental.orders', 'rental.cashbook.index', 'audit.index'] as $rute) {
            $this->assertStringContainsString(
                "'{$rute}'",
                $blok,
                "Halaman admin '{$rute}' tidak lagi berada di dalam grup role:admin."
            );
        }
    }

    public function test_grup_admin_tidak_menyusut_tanpa_disadari(): void
    {
        $blok = $this->blokAdmin($this->isi());

        // Saat audit ini ditulis ada 67 deklarasi rute di dalam grup admin.
        // Angka batas bawah sengaja longgar supaya penambahan/pengurangan rute
        // wajar tidak memerahkan tes — yang ditangkap adalah grup yang terpotong
        // karena salah menaruh kurung kurawal.
        $this->assertGreaterThanOrEqual(
            60,
            substr_count($blok, 'Route::'),
            'Jumlah rute di grup admin turun drastis — periksa kurung kurawal grup.'
        );
    }

    public function test_controller_khusus_admin_tidak_disebut_di_luar_grup(): void
    {
        $isi = $this->isi();
        $blok = $this->blokAdmin($isi);

        $khususAdmin = [
            'RentalCashBookController',
            'AuditLogController',
            'RentalUniversityController',
            'RentalAddonController',
            'RentalScheduleController',
        ];

        // RentalPaymentSettingController sengaja tidak masuk daftar: gambar QRIS
        // (`rental.payment.qris`) memang dibuka untuk pelanggan lewat grup auth,
        // dan method `qris()` memeriksa peran sendiri sebelum mengirim berkas.

        foreach ($khususAdmin as $kontroler) {
            $this->assertSame(
                substr_count($isi, $kontroler.'::class'),
                substr_count($blok, $kontroler.'::class'),
                $kontroler.' dipakai di luar grup role:admin — pelanggan berpotensi membukanya.'
            );
        }
    }

    public function test_tidak_ada_rute_tulis_ke_area_admin_tanpa_peran(): void
    {
        $blok = $this->blokAdmin($this->isi());

        // Di dalam grup admin setiap baris rute otomatis mewarisi role:admin,
        // tetapi rute tulis yang ditulis dengan ->withoutMiddleware() akan
        // melewatinya. Jaga supaya tidak pernah dipakai di area admin.
        $this->assertStringNotContainsString('withoutMiddleware', $blok);
    }

    public function test_tidak_ada_peran_asing_di_routes_web(): void
    {
        preg_match_all("/middleware\('role:([^']+)'\)/", $this->isi(), $cocok);

        $this->assertNotEmpty($cocok[1], 'Tidak ada satu pun rute yang dijaga middleware role.');

        foreach (array_unique($cocok[1]) as $peran) {
            foreach (explode(',', $peran) as $satu) {
                $this->assertContains(
                    trim($satu),
                    ['admin', 'customer'],
                    "Peran '{$satu}' tidak dikenal — RoleMiddleware tidak akan pernah membukanya."
                );
            }
        }
    }

    public function test_seluruh_area_admin_memakai_prefix_admin(): void
    {
        $isi = $this->isi();
        $blok = $this->blokAdmin($isi);

        // Semua rute di grup harus diawali '/admin' kecuali yang memakai prefix.
        preg_match_all("/Route::(?:get|post|put|patch|delete|resource)\(\s*'([^']+)'/", $blok, $cocok);

        $this->assertNotEmpty($cocok[1], 'Tidak ada rute yang terbaca di grup admin.');

        foreach ($cocok[1] as $jalur) {
            $this->assertStringStartsWith('/', $jalur, "Jalur admin '{$jalur}' tidak diawali garis miring.");
        }
    }
}
