<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman apresiasi dan panel admin yang harus "terlihat tanpa menggulir".
 *
 * Dua keluhan pemilik usaha:
 *
 *  1. Admin harus menggulir ke dasar kartu untuk melanjutkan langkah, dan tidak
 *     tahu unit sudah sampai tahap berapa.
 *  2. Tautan apresiasi menyuruh orang "Masuk" dulu sebelum bisa menekan suka,
 *     padahal target tautan itu justru orang tanpa akun.
 *
 * Tes ini membaca berkas (tanpa basis data) supaya pagarnya ikut berjalan di
 * lingkungan tanpa MySQL.
 */
class AppreciationAndAdminFlowTest extends TestCase
{
    // ── Halaman apresiasi ───────────────────────────────────────────────────

    public function test_tombol_suka_tidak_lagi_bergantung_pada_status_masuk(): void
    {
        $view = (string) File::get(resource_path('views/rental/public-like.blade.php'));

        $this->assertStringContainsString("route('rental.order.like', \$token)", $view);
        $this->assertStringNotContainsString("auth()->check() && auth()->user()->role === 'customer'", $view);
        $this->assertStringContainsString('Tidak perlu akun', $view);
    }

    public function test_rute_suka_tamu_berada_di_luar_grup_pelanggan(): void
    {
        $routes = (string) File::get(base_path('routes/web.php'));

        $this->assertMatchesRegularExpression(
            "/Route::post\\('\\/apresiasi\\/\\{token\\}\\/suka'[^;]*throttle:20,1[^;]*name\\('rental\\.order\\.like'\\);/",
            $routes,
            'Rute suka tamu harus tetap ada dengan throttle 20/menit.'
        );

        foreach (explode("\n", $routes) as $baris) {
            if (str_contains($baris, "'/apresiasi/{token}/suka'")) {
                $this->assertStringNotContainsString(
                    'role:',
                    $baris,
                    'Rute suka tidak boleh memakai role:customer — tamu harus bisa menekannya.'
                );
            }
        }
    }

    public function test_tabel_suka_tamu_dan_kelas_penghitung_ada(): void
    {
        $this->assertFileExists(app_path('Support/OrderAppreciation.php'));

        $migrasi = (string) File::get(base_path('database/migrations/2026_11_23_090000_create_rental_order_guest_likes_table.php'));

        $this->assertStringContainsString("'rental_order_guest_likes'", $migrasi);
        $this->assertStringContainsString("unique(['rental_order_id', 'visitor_key'])", $migrasi);

        $kelas = (string) File::get(app_path('Support/OrderAppreciation.php'));
        $this->assertStringContainsString('public static function count(', $kelas);
        $this->assertStringContainsString('public static function toggle(', $kelas);
    }

    public function test_suka_tamu_tidak_membuat_halaman_500_saat_migrasi_tertinggal(): void
    {
        /*
         * Kejadian nyata 2 Desember 2026: `git pull` lalu membuka `/sewa/9`
         * sebelum `php artisan migrate` → SQLSTATE[42S02] tabel
         * `rental_order_guest_likes` belum ada, seluruh halaman pesanan 500.
         * Isi halaman itu sehat; hanya satu fitur tambahan yang belum punya
         * tabel. Penghitung suka sekarang memeriksa keberadaan tabel dan
         * mengabaikan suka tamu bila belum ada — halaman tetap terbuka dan log
         * menyebut perintah yang harus dijalankan.
         */
        $kelas = (string) File::get(app_path('Support/OrderAppreciation.php'));

        $this->assertStringContainsString('private static function hasGuestTable()', $kelas);
        $this->assertStringContainsString("Schema::hasTable('rental_order_guest_likes')", $kelas);
        $this->assertStringContainsString('php artisan migrate', $kelas, 'Peringatan log harus menyebut perintah perbaikannya.');
        $this->assertSame(3, substr_count($kelas, 'self::hasGuestTable()'),
            'Penghitung, pemeriksa status suka, dan pemasang suka semuanya harus memakai pagar yang sama.');

        // Pemanggil di halaman pesanan tidak melakukan kueri langsung.
        $controller = (string) File::get(app_path('Http/Controllers/RentalOrderController.php'));
        $this->assertStringNotContainsString("DB::table('rental_order_guest_likes')", $controller);
    }

    public function test_angka_suka_di_halaman_pesanan_memakai_penghitung_yang_sama(): void
    {
        $controller = (string) File::get(app_path('Http/Controllers/RentalOrderController.php'));

        $this->assertStringContainsString('OrderAppreciation::count', $controller);
        $this->assertStringNotContainsString("DB::table('rental_order_likes')->where('rental_order_id', \$order->id)->count()", $controller);
    }

    // ── Panel admin ─────────────────────────────────────────────────────────

    public function test_kartu_unit_admin_menampilkan_lima_tahap_di_atas(): void
    {
        $detail = (string) File::get(resource_path('views/rental/admin-detail.blade.php'));

        $this->assertStringContainsString("@include('rental._unit_trail', ['unit' => \$unit])", $detail);

        // Jejak harus muncul sebelum panel langkah berikutnya, bukan di lipatan
        // "Riwayat dan perkembangan" di dasar kartu.
        $posTrail = strpos($detail, "rental._unit_trail");
        $posNext = strpos($detail, "rental.admin-next-step");
        $posRiwayat = strpos($detail, 'id="riwayat-');

        $this->assertNotFalse($posTrail);
        $this->assertNotFalse($posNext);
        $this->assertLessThan($posNext, $posTrail, 'Jejak tahap harus tampil sebelum panel langkah berikutnya.');

        if ($posRiwayat !== false) {
            $this->assertLessThan($posRiwayat, $posTrail, 'Jejak tahap tidak boleh berada di lipatan riwayat.');
        }
    }

    public function test_jejak_tahap_menyebut_nama_tiap_langkah(): void
    {
        $trail = (string) File::get(resource_path('views/rental/_unit_trail.blade.php'));

        $this->assertStringContainsString("\\App\\Support\\RentalLabels::PROGRESS_STEPS", $trail);
        $this->assertStringContainsString('RentalLabels::progress($step)', $trail);
        $this->assertStringContainsString('aria-current="step"', $trail);
        $this->assertStringContainsString('data-state=', $trail);

        $css = (string) File::get(public_path('css/berkah-admin.css'));
        $this->assertStringContainsString('.adm-trail {', $css);
        $this->assertStringContainsString('.adm-trail__item[data-state="sekarang"]', $css);
    }

    public function test_unggah_pratinjau_bisa_dilakukan_dari_panel_langkah_berikutnya(): void
    {
        $next = (string) File::get(resource_path('views/rental/admin-next-step.blade.php'));

        $this->assertStringContainsString("@include('rental._design_upload', ['unit' => \$unit, 'designPrefix' => 'next-'])", $next);
        $this->assertStringContainsString("\$nextStepBlocker && \$nextStepAnchor === 'desain'", $next);

        $upload = (string) File::get(resource_path('views/rental/_design_upload.blade.php'));
        $this->assertStringContainsString('$designPrefix', $upload);

        $css = (string) File::get(public_path('css/berkah-admin.css'));
        $this->assertStringContainsString('.adm-next__inline', $css);
    }

    public function test_form_unggah_tidak_menghasilkan_id_ganda(): void
    {
        $detail = (string) File::get(resource_path('views/rental/admin-detail.blade.php'));
        $upload = (string) File::get(resource_path('views/rental/_design_upload.blade.php'));

        // Partial dipakai dua kali di halaman yang sama; id kolom harus memakai
        // awalan yang bisa dibedakan.
        $this->assertStringContainsString("{{ \$designPrefix }}design-image-", $upload);
        $this->assertStringContainsString("{{ \$designPrefix }}design-note-", $upload);

        // Form lama di lipatan desain sudah digantikan partial, bukan disalin.
        $this->assertStringNotContainsString('id="design-image-{{ $unit->id }}"', $detail);
    }
}
