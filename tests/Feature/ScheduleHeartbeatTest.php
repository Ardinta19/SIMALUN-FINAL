<?php

namespace Tests\Feature;

use App\Support\ScheduleHeartbeat;
use Tests\TestCase;

/**
 * Denyut penjadwal.
 *
 * Penjadwal yang mati adalah kegagalan tanpa gejala: konfirmasi tidak
 * dibatalkan, pelunasan tidak jatuh tempo, pengingat tidak terkirim, dan tidak
 * ada satu pun layar yang berubah. Karena itu kesepakatan yang dijaga tes ini
 * adalah: setiap tugas terjadwal WAJIB menulis denyut, dan dasbor WAJIB
 * menampilkan umurnya beserta jalan keluarnya.
 */
class ScheduleHeartbeatTest extends TestCase
{
    public function test_umur_denyut_dibaca_dalam_bahasa_manusia(): void
    {
        $this->assertSame('belum pernah tercatat', ScheduleHeartbeat::ageLabel(null));
        $this->assertSame('baru saja', ScheduleHeartbeat::ageLabel(0));
        $this->assertSame('baru saja', ScheduleHeartbeat::ageLabel(59));
        $this->assertSame('1 menit lalu', ScheduleHeartbeat::ageLabel(60));
        $this->assertSame('59 menit lalu', ScheduleHeartbeat::ageLabel(3599));
        $this->assertSame('1 jam lalu', ScheduleHeartbeat::ageLabel(3600));
        $this->assertSame('23 jam lalu', ScheduleHeartbeat::ageLabel(86399));
        $this->assertSame('2 hari lalu', ScheduleHeartbeat::ageLabel(172800));
    }

    public function test_keadaan_tugas_ditentukan_umur_dan_galat(): void
    {
        $this->assertSame('never', ScheduleHeartbeat::stateFor(null, 600));
        $this->assertSame('ok', ScheduleHeartbeat::stateFor(0, 600));
        // Tepat di batas toleransi masih dianggap wajar.
        $this->assertSame('ok', ScheduleHeartbeat::stateFor(600, 600));
        $this->assertSame('late', ScheduleHeartbeat::stateFor(601, 600));
        $this->assertSame('error', ScheduleHeartbeat::stateFor(5, 600, 'koneksi putus'));

        // Galat kosong bukan galat: jangan menyalakan peringatan tanpa isi.
        $this->assertSame('ok', ScheduleHeartbeat::stateFor(5, 600, ''));
    }

    public function test_ringkasan_membedakan_penjadwal_mati_dari_satu_tugas_gagal(): void
    {
        $baris = fn (string $keadaan, ?int $umur) => [
            'key' => $keadaan, 'label' => $keadaan, 'detail' => '', 'jadwal' => 'tiap menit',
            'at' => null, 'umur' => $umur, 'umur_teks' => ScheduleHeartbeat::ageLabel($umur),
            'toleransi' => 600, 'toleransi_teks' => '10 menit', 'state' => $keadaan, 'error' => null,
        ];

        // Satu tugas telat, sisanya sehat.
        $sebagian = ScheduleHeartbeat::ringkasan([$baris('late', 900), $baris('ok', 20), $baris('ok', 30)]);
        $this->assertFalse($sebagian['berjalan']);
        $this->assertFalse($sebagian['semua_bermasalah'], 'Satu tugas telat bukan berarti penjadwal mati.');
        $this->assertSame(2, $sebagian['sehat']);
        $this->assertCount(1, $sebagian['bermasalah']);
        $this->assertSame('late', $sebagian['utama']['state']);

        // Semua tugas diam.
        $semua = ScheduleHeartbeat::ringkasan([$baris('never', null), $baris('late', 900)]);
        $this->assertTrue($semua['semua_bermasalah']);
        $this->assertSame('late', $semua['utama']['state'], 'Yang paling lama menganggur didahulukan.');

        // Sehat semua.
        $sehat = ScheduleHeartbeat::ringkasan([$baris('ok', 5)]);
        $this->assertTrue($sehat['berjalan']);
        $this->assertNull($sehat['utama']);
        $this->assertFalse($sehat['semua_bermasalah']);
    }

    public function test_setiap_tugas_punya_jadwal_dan_toleransi(): void
    {
        $tugas = ScheduleHeartbeat::tasks();

        $this->assertSame(
            ['expire-confirmations', 'expire-payments', 'remind', 'close-events', 'prune-notifications'],
            array_keys($tugas),
            'Daftar tugas berubah tanpa memperbarui dasbor dan panduan.'
        );

        foreach ($tugas as $kunci => $definisi) {
            $this->assertNotSame('', trim($definisi['label']), 'Label kosong: '.$kunci);
            $this->assertNotSame('', trim($definisi['detail']), 'Penjelasan kosong: '.$kunci);
            $this->assertNotSame('', trim($definisi['jadwal']), 'Jadwal kosong: '.$kunci);
            $this->assertGreaterThan(0, $definisi['toleransi'], 'Toleransi harus positif: '.$kunci);
        }

        // Tugas tiap menit diberi toleransi 10 menit: satu putaran meleset
        // karena server sibuk tidak boleh langsung memerahkan dasbor.
        $this->assertSame(600, $tugas['expire-confirmations']['toleransi']);
        $this->assertSame(600, $tugas['expire-payments']['toleransi']);
        $this->assertSame(1200, $tugas['remind']['toleransi']);
    }

    public function test_pemindai_xendit_diawasi_hanya_bila_sakelar_test_aktif(): void
    {
        // Fitur tertutup: tidak ada kartu yang selalu merah karena sweep mati.
        $this->assertArrayNotHasKey('xendit-sweep-review', ScheduleHeartbeat::tasks());
        $this->assertArrayNotHasKey('xendit-sweep-bookings', ScheduleHeartbeat::tasks());

        config(['xendit.internal_worker_enabled' => true]);
        $tugas = ScheduleHeartbeat::tasks();
        $this->assertArrayHasKey('xendit-sweep-review', $tugas);
        $this->assertSame(600, $tugas['xendit-sweep-review']['toleransi']);
        $this->assertArrayNotHasKey('xendit-sweep-bookings', $tugas);

        config([
            'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true,
        ]);
        $tugas = ScheduleHeartbeat::tasks();
        $this->assertArrayHasKey('xendit-sweep-bookings', $tugas);
        $this->assertSame(600, $tugas['xendit-sweep-bookings']['toleransi']);

        // Kedua perintah tetap menulis denyut lewat record() bila dijalankan.
        $this->assertStringContainsString(
            "ScheduleHeartbeat::record('xendit-sweep-review'",
            (string) file_get_contents(app_path('Console/Commands/SweepXenditReview.php'))
        );
        $this->assertStringContainsString(
            "ScheduleHeartbeat::record('xendit-sweep-bookings'",
            (string) file_get_contents(app_path('Console/Commands/SweepXenditBookings.php'))
        );
    }

    public function test_setiap_perintah_terjadwal_menulis_denyut(): void
    {
        $console = (string) file_get_contents(base_path('routes/console.php'));
        $prune = (string) file_get_contents(app_path('Console/Commands/PruneNotifications.php'));
        $sweepReview = (string) file_get_contents(app_path('Console/Commands/SweepXenditReview.php'));
        $sweepBookings = (string) file_get_contents(app_path('Console/Commands/SweepXenditBookings.php'));
        $gabungan = $console.$prune.$sweepReview.$sweepBookings;

        foreach (array_keys(ScheduleHeartbeat::tasks()) as $kunci) {
            $this->assertStringContainsString(
                "ScheduleHeartbeat::record('".$kunci."'",
                $gabungan,
                'Tugas '.$kunci.' terjadwal tetapi tidak menulis denyut, jadi kegagalannya tidak akan terlihat.'
            );
        }

        // Jalur empat perintah ada di routes/console.php; pembersihan notifikasi
        // berupa kelas perintah tersendiri.
        $this->assertStringContainsString("record('prune-notifications'", $prune);
    }

    public function test_galat_tercatat_lalu_diteruskan(): void
    {
        $sumber = (string) file_get_contents(app_path('Support/ScheduleHeartbeat.php'));

        // Denyut ditulis SEBELUM galat dilempar ulang: kalau urutannya dibalik,
        // kegagalan terakhir tidak pernah tercatat.
        $this->assertStringContainsString('catch (Throwable $galat)', $sumber);
        $this->assertStringContainsString('self::beat($tugas, $galat);', $sumber);
        $this->assertStringContainsString('throw $galat;', $sumber);
        $this->assertLessThan(
            strpos($sumber, 'throw $galat;'),
            strpos($sumber, 'self::beat($tugas, $galat);'),
            'Denyut harus ditulis sebelum galat diteruskan.'
        );

        // Penyimpanan sementara, bukan tabel: isinya hanya riwayat "terakhir jalan".
        $this->assertStringContainsString('Cache::put(self::PREFIX.$tugas', $sumber);
        $this->assertStringContainsString('public const TTL', $sumber);
    }

    public function test_dasbor_menampilkan_kartu_dan_pita_peringatan(): void
    {
        $dasbor = (string) file_get_contents(resource_path('views/roles/admin/dashboard.blade.php'));

        $this->assertStringContainsString('dash-denyut-card', $dasbor);
        $this->assertStringContainsString('Tugas otomatis', $dasbor);
        $this->assertStringContainsString('$denyutStatus', $dasbor);
        $this->assertStringContainsString('$baris[\'umur_teks\']', $dasbor);

        // Peringatan hanya muncul saat ada yang berhenti, dan menyebut jalan keluar.
        $this->assertStringContainsString("! \$denyut['berjalan']", $dasbor);
        $this->assertStringContainsString('php artisan schedule:work', $dasbor);
        $this->assertStringContainsString('data terlihat normal padahal sudah tertinggal', $dasbor);
        // Dua sebab dibedakan: penjadwal mati vs satu tugas gagal.
        $this->assertStringContainsString("\$denyut['semua_bermasalah']", $dasbor);
        $this->assertStringContainsString("route('admin.help') }}#penjadwal", $dasbor);

        // Keadaan tidak boleh disampaikan lewat warna saja.
        $this->assertStringContainsString('bk-sr-only">Keadaan:', $dasbor);

        $panduan = (string) file_get_contents(resource_path('views/roles/admin/help.blade.php'));
        $this->assertStringContainsString('id="penjadwal"', $panduan);
        $this->assertStringContainsString('schedule:list', $panduan);
        // Daftar tugas di panduan dibaca dari sumber yang sama, bukan disalin.
        $this->assertStringContainsString('ScheduleHeartbeat::tasks()', $panduan);
    }

    public function test_gaya_kartu_denyut_tanpa_kaca(): void
    {
        $css = (string) file_get_contents(public_path('css/berkah-dashboard.css'));

        $this->assertStringContainsString('.dash-denyut__row', $css);
        foreach (['ok', 'late', 'never', 'error'] as $keadaan) {
            $this->assertStringContainsString('data-state="'.$keadaan.'"', $css, 'Keadaan '.$keadaan.' tidak punya gaya.');
        }

        // Tidak ada kaca di kartu yang selalu terlihat (penyebab panel tersendat).
        $awal = strpos($css, '.dash-denyut {');
        $blok = substr($css, $awal, strpos($css, '@media (max-width: 520px)', $awal) - $awal);
        $this->assertStringNotContainsString('backdrop-filter', $blok);
        $this->assertStringNotContainsString('filter: blur(', $blok);
    }
}
