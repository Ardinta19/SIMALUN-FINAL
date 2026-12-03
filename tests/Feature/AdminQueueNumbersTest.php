<?php

namespace Tests\Feature;

use App\Support\AdminQueues;
use Tests\TestCase;

/**
 * Satu definisi untuk "apa yang menunggu admin".
 *
 * Sebelumnya enam angka antrean ditulis dua kali: di `AdminQueues` (pil daftar
 * pesanan) dan di `DashboardController` (13 penghitung). Cocok selama kedua
 * salinan tidak disentuh, tetapi satu suntingan cukup untuk membuat dasbor
 * bilang 5 sementara pil bilang 7 — dan admin berhenti mempercayai keduanya.
 *
 * Tes ini menjaga: (1) definisi hanya di `AdminQueues`, (2) dasbor memakainya,
 * (3) judul halaman membedakan jumlah TUGAS dan jumlah UNIT.
 */
class AdminQueueNumbersTest extends TestCase
{
    public function test_enam_antrean_alur_dan_satu_antrean_tambahan(): void
    {
        $this->assertSame(
            ['pending', 'design', 'transport', 'payment', 'review', 'return_overdue'],
            AdminQueues::chipKeys(),
            'Pil antrean harus tetap enam dan urut alur kerja.'
        );

        $aturan = AdminQueues::rules();
        // Tujuh aturan alur + tiga yang bukan pil: pembatalan penjual (keadaan
        // akhir), "hari ini" (satu hari kerja, bukan satu tahap), dan
        // "ubah jadwal" (keputusan yang menyela alur, bukan tahap di dalamnya).
        $this->assertCount(9, $aturan, 'Pembatalan penjual, hari ini, dan ubah jadwal tetap dipantau, tetapi bukan pil alur.');
        $this->assertFalse($aturan['seller_cancelled']['chip'], 'Pembatalan penjual bukan tahap alur, jadi bukan pil.');
        $this->assertFalse($aturan['today']['chip'], 'Hari ini bukan tahap alur, jadi bukan pil.');
        $this->assertFalse($aturan['schedule']['chip'], 'Keputusan jadwal menyela alur, jadi bukan pil.');

        // Setiap antrean punya status filter, label, dan catatan.
        foreach ($aturan as $kunci => $satu) {
            $this->assertNotSame('', trim($satu['label']), 'Label kosong: '.$kunci);
            $this->assertNotSame('', trim($satu['note']), 'Catatan kosong: '.$kunci);
            $this->assertNotSame('', trim($satu['status']), 'Status filter kosong: '.$kunci);
        }
    }

    public function test_ringkasan_membedakan_tugas_dan_unit(): void
    {
        $sumber = (string) file_get_contents(app_path('Support/AdminQueues.php'));

        // Unit dihitung unik: satu unit bisa masuk dua antrean (menunggu
        // konfirmasi + perlu ongkos), jadi jumlah tugas ≥ jumlah unit.
        $this->assertStringContainsString('public static function summary(', $sumber);
        $this->assertStringContainsString('count(array_unique($unit))', $sumber);
        $this->assertStringContainsString("\$tugas += \$antrean['count'];", $sumber);

        // Angka per antrean dihitung dari daftar id yang sama — bukan kueri
        // hitung terpisah yang bisa menyimpang dari daftarnya.
        $this->assertStringContainsString("'count' => count(\$ids)", $sumber);
    }

    public function test_dasbor_memakai_sumber_yang_sama(): void
    {
        $dasbor = (string) file_get_contents(app_path('Http/Controllers/DashboardController.php'));

        $this->assertStringContainsString('AdminQueues::counts()', $dasbor);
        $this->assertStringContainsString('AdminQueues::summary(', $dasbor);
        $this->assertStringContainsString("AdminQueues::rule('seller_cancelled')", $dasbor);

        // Kueri duplikat tidak boleh kembali.
        foreach ([
            "RentalOrderUnit::where('status', 'pending')->count()",
            "RentalPayment::where('status', 'pending')->count()",
            'RentalOrderUnit::needsPaymentReview()->count()',
            'whereDoesntHave(\'previews\')->count()',
        ] as $duplikat) {
            $this->assertStringNotContainsString($duplikat, $dasbor, 'Kueri antrean ditulis ulang di dasbor: '.$duplikat);
        }

        // Lima variabel lama tetap ada supaya view tidak perlu diubah semua.
        foreach (['$rentalPending', '$rentalPaymentPending', '$rentalReview', '$rentalQuoteNeeded', '$rentalDesignNeeded'] as $variabel) {
            $this->assertStringContainsString($variabel.' =', $dasbor);
        }
    }

    public function test_judul_menyebut_tugas_dan_unit(): void
    {
        $daftar = (string) file_get_contents(resource_path('views/rental/admin.blade.php'));
        $this->assertStringContainsString('{{ $antreanTotal }} tugas pada {{ $antreanUnit }} unit', $daftar);

        $dasbor = (string) file_get_contents(resource_path('views/roles/admin/dashboard.blade.php'));
        $this->assertStringContainsString("{{ \$attentionTotal }} tugas · {{ \$ringkasanAntrean['units'] }} unit", $dasbor);

        // Controller mengirim angka unit ke view daftar pesanan.
        $kontroler = (string) file_get_contents(app_path('Http/Controllers/RentalOrderController.php'));
        $this->assertStringContainsString("AdminQueues::summary()['units']", $kontroler);
        $this->assertStringContainsString("'antreanUnit'", $kontroler);
    }

    public function test_dasbor_menghitung_pembatalan_penjual_lewat_antrean(): void
    {
        $dasbor = (string) file_get_contents(resource_path('views/roles/admin/dashboard.blade.php'));

        // Baris "batal penjual" tetap ada di daftar tugas, jadi ia harus ikut
        // dihitung saat menjumlahkan tugas dan unit — kalau tidak, chip tugas
        // lebih kecil daripada isi daftarnya sendiri.
        $kontroler = (string) file_get_contents(app_path('Http/Controllers/DashboardController.php'));
        $this->assertStringContainsString("'seller_cancelled'", $kontroler);
        $this->assertStringContainsString('$ringkasanAntrean', $kontroler);
        $this->assertStringContainsString('$ringkasanAntrean', $dasbor);
    }

    public function test_memo_antrean_dibersihkan_pada_batas_permintaan_web(): void
    {
        $middleware = (string) file_get_contents(app_path('Http/Middleware/ResetAdminQueues.php'));
        $bootstrap = (string) file_get_contents(base_path('bootstrap/app.php'));
        $this->assertSame(2, substr_count($middleware, 'AdminQueues::forget();'));
        $this->assertStringContainsString('finally {', $middleware);
        $this->assertStringContainsString('$middleware->web(prepend: [ResetAdminQueues::class])', $bootstrap);
    }
}
