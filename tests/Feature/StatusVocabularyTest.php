<?php

namespace Tests\Feature;

use App\Support\RentalLabels;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Satu keadaan, satu nama.
 *
 * Kosakata status dulu bercabang di dua tempat yang mudah dilihat pengguna:
 * kartu pesanan pelanggan menulis "Menunggu" sementara penyaring di atasnya
 * menulis "Menunggu konfirmasi", dan label kegiatan pada jadwal ditulis dua
 * kali di dalam satu view. Dua salinan berarti dua tempat yang bisa berubah
 * sendiri-sendiri — dan admin yang harus menebak apakah keduanya hal yang sama.
 */
class StatusVocabularyTest extends TestCase
{
    public function test_label_kegiatan_jadwal_berasal_dari_satu_peta(): void
    {
        $this->assertSame(['receiving', 'event', 'returning'], array_keys(RentalLabels::SCHEDULE_ACTIVITY));
        $this->assertSame('Penerimaan', RentalLabels::activity('receiving'));
        $this->assertSame('Pengembalian', RentalLabels::activity('returning'));
        $this->assertSame('—', RentalLabels::activity(null));
    }

    public function test_view_jadwal_tidak_lagi_menulis_label_kegiatan_sendiri(): void
    {
        $view = (string) File::get(resource_path('views/rental/schedule.blade.php'));

        $this->assertStringContainsString('RentalLabels::SCHEDULE_ACTIVITY', $view);
        $this->assertStringContainsString('RentalLabels::activity(', $view);
        $this->assertStringNotContainsString("'receiving' => 'Penerimaan'", $view, 'Label kegiatan ditulis ulang di view.');
    }

    public function test_kartu_pesanan_pelanggan_memakai_label_yang_sama_dengan_penyaring(): void
    {
        $view = (string) File::get(resource_path('views/rental/index.blade.php'));

        $this->assertStringContainsString('RentalLabels::CUSTOMER_STATUS', $view);
        $this->assertStringNotContainsString('<span>Menunggu: ', $view, 'Kartu pesanan memakai nama status versi pendek.');
        $this->assertStringNotContainsString('<span>Dikonfirmasi: ', $view);
    }
}
