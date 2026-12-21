<?php

namespace Tests\Feature;

use App\Support\AdminQueues;
use App\Support\DepositPolicy;
use App\Support\UnitJourney;
use Tests\TestCase;

/**
 * Perjalanan satu unit: siapa yang ditunggu, apa langkahnya, mengapa, dan
 * sampai kapan.
 *
 * Sebelum putaran 56 jawaban itu ada di empat tempat yang tidak dijamin sama
 * (blok `notice` di halaman unit, chip daftar pesanan, pil antrean admin, dan
 * panel "langkah berikutnya" admin). Tes ini menjaga dua hal sekaligus:
 *
 *  1. urutan 13 aturan di `UnitJourney::fromFacts()` — aturan pertama yang
 *     cocok menang, dan tidak ada keadaan yang lolos tanpa jawaban;
 *  2. kenyataan bahwa keempat tempat itu sekarang membaca kelas ini, bukan
 *     salinan aturannya sendiri.
 *
 * Semua pemeriksaan aturan memakai `fromFacts()` (murni, tanpa basis data),
 * sehingga bisa dijalankan di lingkungan tanpa DB — penting karena suite repo
 * ini sebagian besar berupa pemeriksaan sumber.
 */
class UnitJourneyTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    /** Fakta dasar satu unit terkonfirmasi yang belum dikerjakan. */
    private function fakta(array $ganti = []): array
    {
        return array_merge([
            'status' => 'confirmed',
            'progress' => 'waiting',
            'transport_required' => false,
            'transport_quote' => null,
            'transport_approved' => false,
            'has_preview' => true,
            'preview_pending' => false,
            'preview_revision' => false,
            'preview_version' => 1,
            'design_approved' => true,
            'design_overridden' => false,
            'payment_rejected' => false,
            'payment_pending' => false,
            'payable' => 100000,
            'outstanding' => 0,
            'net_paid' => 100000,
            'can_submit' => false,
            'late_eligible' => false,
            'cancel_requested' => false,
            'cancel_code' => null,
            'cancel_responsibility' => null,
            'rated' => false,
            'starts_on' => '2026-12-10',
            'ends_on' => '2026-12-11',
            'event_on' => '2026-12-10',
            'hari_ini' => '2026-12-01',
            'confirmation_deadline' => '2026-12-02T15:00:00+07:00',
            'design_deadline' => null,
            'payment_deadline' => '2026-12-09T23:59:00+07:00',
        ], $ganti);
    }

    private function journey(array $ganti = []): array
    {
        return UnitJourney::fromFacts($this->fakta($ganti));
    }

    /* ---------------------------------------------------------------------
       Kosakata
       ------------------------------------------------------------------ */

    public function test_kosakata_pelanggan_hanya_tiga_kata(): void
    {
        $this->assertSame('Menunggu kamu', UnitJourney::VOCABULARY[UnitJourney::CUSTOMER]);
        $this->assertSame('Menunggu admin', UnitJourney::VOCABULARY[UnitJourney::ADMIN]);
        $this->assertSame('Tidak ada tindakan', UnitJourney::VOCABULARY[UnitJourney::NONE]);
        $this->assertCount(3, UnitJourney::VOCABULARY);
    }

    public function test_kosakata_admin_tidak_menyapa_dirinya_sendiri(): void
    {
        // "Menunggu kamu" di halaman admin berarti "menunggu pelanggan".
        $this->assertSame('Menunggu pelanggan', UnitJourney::vocabularyFor(UnitJourney::CUSTOMER, 'admin'));
        $this->assertSame('Giliranmu', UnitJourney::vocabularyFor(UnitJourney::ADMIN, 'admin'));
        $this->assertSame('Selesai', UnitJourney::vocabularyFor(UnitJourney::NONE, 'admin'));
        // Audiens pelanggan tetap memakai kata aslinya.
        $this->assertSame('Menunggu kamu', UnitJourney::vocabularyFor(UnitJourney::CUSTOMER));
    }

    public function test_judul_pelanggan_tidak_menyuruh_mengerjakan_tugas_admin(): void
    {
        // Giliran pelanggan: kalimat kerja apa adanya.
        $this->assertSame('Tinjau pratinjau desain', UnitJourney::customerLabel($this->journey([
            'preview_pending' => true, 'preview_version' => 1,
        ])));

        // Bola di admin: judulnya berbunyi menunggu, bukan perintah.
        $this->assertSame('Menunggu pratinjau desain', UnitJourney::customerLabel($this->journey([
            'has_preview' => false, 'design_approved' => false,
        ])));
        $this->assertSame('Menunggu pengerjaan dimulai', UnitJourney::customerLabel($this->journey()));
        $this->assertSame('Papan sedang dikerjakan', UnitJourney::customerLabel($this->journey(['progress' => 'production'])));
        $this->assertSame('Menunggu serah terima', UnitJourney::customerLabel($this->journey(['progress' => 'ready'])));
        $this->assertSame('Menunggu konfirmasi admin', UnitJourney::customerLabel($this->journey(['status' => 'pending'])));
        $this->assertSame('Bukti pembayaran sedang diperiksa', UnitJourney::customerLabel($this->journey(['payment_pending' => true])));

        // Panel admin tetap memakai kalimat kerja (bukan "menunggu …").
        $this->assertSame('Mulai pengerjaan', $this->journey()['label']);
    }

    public function test_halaman_unit_memakai_judul_pelanggan(): void
    {
        $blok = $this->baca('resources/views/rental/_journey.blade.php');
        $kartu = $this->baca('resources/views/rental/show.blade.php');

        $this->assertStringContainsString('UnitJourney::customerLabel($journey)', $blok);
        $this->assertStringContainsString('UnitJourney::customerLabel($journeyUnit)', $kartu);
        // Tautan alasan pembatalan tidak lagi hilang saat tombolnya "pesan ulang".
        $this->assertStringContainsString('@if($dibatalkan)', $blok);
    }

    /* ---------------------------------------------------------------------
       13 aturan, berurutan
       ------------------------------------------------------------------ */

    public function test_unit_menunggu_konfirmasi_bola_di_admin(): void
    {
        $journey = $this->journey(['status' => 'pending']);

        $this->assertSame('confirm', $journey['key']);
        $this->assertSame('Konfirmasi unit', $journey['label']);
        $this->assertTrue($journey['waiting_admin']);
        $this->assertSame('Menunggu admin', $journey['vocabulary']);
        $this->assertSame('Batas konfirmasi', $journey['deadline_label']);
        $this->assertStringContainsString('WIB', (string) $journey['deadline_teks']);
    }

    public function test_ongkos_dipisah_antara_belum_ditawar_dan_belum_disetujui(): void
    {
        $belumDitawar = $this->journey(['transport_required' => true]);
        $this->assertSame('transport_quote', $belumDitawar['key']);
        $this->assertSame(UnitJourney::ADMIN, $belumDitawar['actor']);

        // Tanpa pemisahan ini, pelanggan disuruh menyetujui ongkos yang belum
        // ada — dan admin tidak pernah melihat tugasnya di panel.
        $belumDisetujui = $this->journey(['transport_required' => true, 'transport_quote' => 75000]);
        $this->assertSame('transport_approve', $belumDisetujui['key']);
        $this->assertSame(UnitJourney::CUSTOMER, $belumDisetujui['actor']);
        $this->assertStringContainsString('Rp 75.000', $belumDisetujui['why']);

        $disetujui = $this->journey(['transport_required' => true, 'transport_quote' => 75000, 'transport_approved' => true]);
        $this->assertTrue(
            ! in_array($disetujui['key'], ['transport_quote', 'transport_approve'], true),
            'Ongkos yang sudah disetujui tidak boleh menahan alur.'
        );
    }

    public function test_pratinjau_menunggu_tinjauan_menyebut_versinya(): void
    {
        $journey = $this->journey(['preview_pending' => true, 'preview_version' => 3]);

        $this->assertSame('design_review', $journey['key']);
        $this->assertSame('Tinjau pratinjau desain', $journey['label']);
        $this->assertStringContainsString('versi 3', $journey['why']);
        $this->assertSame(UnitJourney::CUSTOMER, $journey['actor']);
    }

    public function test_belum_ada_pratinjau_dan_revisi_dua_tugas_berbeda(): void
    {
        $awal = $this->journey(['has_preview' => false, 'preview_version' => null, 'design_approved' => false]);
        $this->assertSame('design_upload', $awal['key']);
        $this->assertSame('Unggah pratinjau desain', $awal['label']);

        $revisi = $this->journey(['preview_revision' => true, 'design_approved' => false]);
        $this->assertSame('design_upload', $revisi['key']);
        $this->assertSame('Unggah pratinjau revisi', $revisi['label']);
        $this->assertStringContainsString('revisi', $revisi['why']);
    }

    public function test_bukti_ditolak_menang_atas_bukti_menunggu(): void
    {
        $journey = $this->journey([
            'payment_rejected' => true,
            'payment_pending' => true,
            'can_submit' => true,
            'outstanding' => 100000,
        ]);

        $this->assertSame('payment_retry', $journey['key']);
        $this->assertSame(UnitJourney::CUSTOMER, $journey['actor']);

        $menunggu = $this->journey(['payment_pending' => true, 'can_submit' => true, 'outstanding' => 50000]);
        $this->assertSame('payment_verify', $menunggu['key']);
        $this->assertSame(UnitJourney::ADMIN, $menunggu['actor']);
    }

    public function test_tagihan_belum_tertutup_menyebut_dp_minimal(): void
    {
        $journey = $this->journey(['outstanding' => 100000, 'can_submit' => true]);

        $this->assertSame('payment_submit', $journey['key']);
        $this->assertStringContainsString('Rp 100.000', $journey['why']);
        $this->assertStringContainsString('Pembayaran pertama minimal Rp 30.000', $journey['why']);
        $this->assertSame('Batas pelunasan', $journey['deadline_label']);
    }

    public function test_pengerjaan_sampai_pengembalian_bola_di_admin(): void
    {
        $mulai = $this->journey();
        $this->assertSame('start_work', $mulai['key']);
        $this->assertSame('Mulai pengerjaan', $mulai['label']);

        $dikerjakan = $this->journey(['progress' => 'production']);
        $this->assertSame('mark_ready', $dikerjakan['key']);
        $this->assertSame(2, $dikerjakan['stage_index']);

        $siap = $this->journey(['progress' => 'ready']);
        $this->assertSame('hand_over', $siap['key']);
        $this->assertSame('Tandai sudah diserahkan', $siap['label']);

        $kembali = $this->journey(['progress' => 'handed_over']);
        $this->assertSame('mark_return', $kembali['key']);
        $this->assertSame(UnitJourney::ADMIN, $kembali['actor']);
    }

    public function test_papan_lewat_tanggal_kembali_mengarahkan_menghubungi_dulu(): void
    {
        $journey = $this->journey(['progress' => 'handed_over', 'ends_on' => '2026-11-28']);

        $this->assertSame('mark_return', $journey['key']);
        $this->assertStringContainsString('Lewat 3 hari', $journey['why']);
        $this->assertStringContainsString('Hubungi pelanggan lebih dulu', $journey['why']);

        // Tepat hari ini belum "lewat".
        $tepat = $this->journey(['progress' => 'handed_over', 'ends_on' => '2026-12-01']);
        $this->assertStringNotContainsString('Lewat', $tepat['why']);
    }

    public function test_serah_terima_belum_lunas_menyebut_sebabnya(): void
    {
        $journey = $this->journey(['progress' => 'ready', 'outstanding' => 40000, 'can_submit' => false]);

        $this->assertSame('hand_over', $journey['key']);
        $this->assertStringContainsString('Tagihan belum lunas', $journey['why']);
    }

    public function test_rating_hanya_sekali_dan_selesai_setelah_itu(): void
    {
        $belum = $this->journey(['progress' => 'returned', 'rated' => false]);
        $this->assertSame('rating', $belum['key']);
        $this->assertSame(UnitJourney::CUSTOMER, $belum['actor']);
        $this->assertSame('selesai', $belum['tone']);

        $sudah = $this->journey(['progress' => 'returned', 'rated' => true]);
        $this->assertSame('done', $sudah['key']);
        $this->assertSame(UnitJourney::NONE, $sudah['actor']);
        $this->assertTrue($sudah['selesai']);
    }

    public function test_pembatalan_tetap_menjelaskan_alasannya(): void
    {
        $dibatalkan = $this->journey(['status' => 'cancelled', 'cancel_code' => 'customer_request']);
        $this->assertSame('cancelled', $dibatalkan['key']);
        $this->assertSame('batal', $dibatalkan['tone']);
        $this->assertSame('Dibatalkan', $dibatalkan['label']);

        // Karena penjual: pelanggan diberi tahu ada pengembalian dana.
        $penjual = $this->journey(['status' => 'cancelled', 'cancel_code' => 'manual', 'cancel_responsibility' => 'seller']);
        $this->assertStringContainsString('pengembalian dana', $penjual['why']);

        // Tenggat pembayaran: selama masa tenggang, bukti masih boleh dikirim.
        $tenggat = $this->journey(['status' => 'cancelled', 'cancel_code' => 'payment_timeout', 'late_eligible' => true]);
        $this->assertSame('payment-submit', $tenggat['action']);
        $this->assertStringContainsString('masa tenggang', $tenggat['why']);
    }

    public function test_tidak_ada_keadaan_tanpa_jawaban(): void
    {
        // Setiap kombinasi status × progres harus menghasilkan jawaban yang
        // bisa dicetak: label, sebab, dan kosakata.
        foreach (['pending', 'confirmed', 'cancelled'] as $status) {
            foreach (['waiting', 'production', 'ready', 'handed_over', 'returned'] as $progress) {
                $journey = UnitJourney::fromFacts($this->fakta(['status' => $status, 'progress' => $progress]));

                $this->assertNotSame('', (string) $journey['label'], $status.'/'.$progress.' tanpa label.');
                $this->assertNotSame('', (string) $journey['why'], $status.'/'.$progress.' tanpa sebab.');
                $this->assertArrayHasKey($journey['actor'], UnitJourney::VOCABULARY);
                $this->assertContains($journey['actor'], [UnitJourney::CUSTOMER, UnitJourney::ADMIN, UnitJourney::NONE]);
            }
        }
    }

    public function test_tahap_selalu_dalam_rentang_lima_langkah(): void
    {
        foreach (['waiting', 'production', 'ready', 'handed_over', 'returned'] as $urutan => $progress) {
            $journey = $this->journey(['progress' => $progress]);
            $this->assertSame($urutan + 1, $journey['stage_index']);
            $this->assertSame(5, $journey['stage_total']);
        }
    }

    /* ---------------------------------------------------------------------
       DP minimal
       ------------------------------------------------------------------ */

    public function test_dp_minimal_tiga_puluh_persen_dengan_lantai_sepuluh_ribu(): void
    {
        $this->assertSame(30000, DepositPolicy::minimum(100000));
        $this->assertSame(300000, DepositPolicy::minimum(1000000));
        // Lantai: 30% dari Rp 20.000 hanya Rp 6.000, jadi lantai yang dipakai.
        $this->assertSame(10000, DepositPolicy::minimum(20000));
        // Tidak pernah melebihi tagihannya sendiri.
        $this->assertSame(5000, DepositPolicy::minimum(5000));
        $this->assertSame(0, DepositPolicy::minimum(0));
        $this->assertSame('Rp 30.000', DepositPolicy::labelFor(100000));
    }

    public function test_pelunasan_selalu_diterima_dan_dp_ditegakkan(): void
    {
        $this->assertTrue(DepositPolicy::acceptsFirstPayment(100000, 100000), 'Lunas harus selalu boleh.');
        $this->assertTrue(DepositPolicy::acceptsFirstPayment(30000, 100000));
        $this->assertFalse(DepositPolicy::acceptsFirstPayment(29999, 100000));
        $this->assertFalse(DepositPolicy::acceptsFirstPayment(1, 100000), 'Rp 1 tidak boleh mengunci tanggal.');

        $this->assertStringContainsString('Pembayaran pertama minimal Rp 30.000', DepositPolicy::explanation(100000));
    }

    public function test_controller_menegakkan_dp_pada_pembayaran_pertama(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalPaymentController.php');

        $this->assertStringContainsString('DepositPolicy::acceptsFirstPayment', $controller);
        // Hanya pembayaran pertama: alokasi manual nol memastikan cicilan
        // berikutnya tetap bebas nominalnya. (Variabel `$allocated` lama kini
        // bernama `$allocation['manual']` sejak proteksi sesi ditambahkan.)
        $this->assertStringContainsString("if (\$allocation['manual'] === 0 &&", $controller);
        $this->assertStringContainsString('Pembayaran pertama minimal', $controller);
    }

    /* ---------------------------------------------------------------------
       Satu sumber untuk empat layar
       ------------------------------------------------------------------ */

    public function test_halaman_unit_memakai_blok_journey(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');
        $blok = $this->baca('resources/views/rental/_journey.blade.php');

        $this->assertStringContainsString('UnitJourney::for($unit', $unit);
        $this->assertStringContainsString("@include('rental._journey'", $unit);
        // Blok `notice` lama (2.900 karakter berisi empat ajakan sekaligus) sudah
        // tidak ada; yang tersisa hanya satu blok journey.
        $this->assertStringNotContainsString('aria-label="Langkah berikutnya untuk unit', $unit);
        $this->assertStringContainsString("\$journey['vocabulary']", $blok);
        $this->assertStringContainsString("\$journey['deadline_teks']", $blok);
        // Tahap tidak diulang: stepper `_progress_steps` di atasnya sudah
        // menyebut "Tahap N dari 5 · …". Dua kalimat sama = dua sumber.
        $this->assertStringNotContainsString("Tahap {{ \$journey['stage_index'] }}", $blok);
        // Unit batal yang masih boleh membayar terlambat tetap bisa dipesan ulang.
        $this->assertStringContainsString("route('rental.unit.reorder', \$unit)", $blok);
    }

    public function test_panel_admin_membaca_journey_bukan_aturan_sendiri(): void
    {
        $panel = $this->baca('resources/views/rental/admin-next-step.blade.php');

        $this->assertStringContainsString('UnitJourney::for($unit)', $panel);
        $this->assertStringContainsString("vocabularyFor(\$journey['actor'], 'admin')", $panel);
        $this->assertStringContainsString("\$journey['why']", $panel);
        // Penghalang tombol tetap dihitung dari aturan server (RentalProgress),
        // tetapi judulnya tidak lagi dari tabel label lokal.
        $this->assertStringNotContainsString('$nextStepLabels = [', $panel);
    }

    public function test_pesan_whatsapp_memakai_keadaan_dari_journey(): void
    {
        $wa = $this->baca('app/Support/RentalWhatsApp.php');

        $this->assertStringContainsString('UnitJourney::for($unit)', $wa);
        // Kata benda, bukan kalimat perintah: pesan keluar sistem.
        $this->assertStringContainsString("'menunggu pelunasan'", $wa);
        $this->assertStringNotContainsString("'menunggu pengerjaan',\n            'production'", $wa);
    }

    public function test_status_whatsapp_mengenali_pengajuan_jadwal_yang_menunggu(): void
    {
        $journey = $this->journey([
            'schedule_pending' => true,
            'schedule_dates' => ['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13'],
            'payment_pending' => true,
        ]);
        $this->assertSame('schedule_decide', $journey['key']);
        $wa = $this->baca('app/Support/RentalWhatsApp.php');
        $this->assertStringContainsString("'schedule_decide' => 'menunggu keputusan admin untuk perubahan jadwal'", $wa);
    }

    /* ---------------------------------------------------------------------
       §7.7: empat keputusan
       ------------------------------------------------------------------ */

    public function test_pelanggan_boleh_batal_saat_pengerjaan_dengan_tanggung_jawab_bahan(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $this->assertStringContainsString("in_array(\$unit->progress, ['waiting', 'production'], true)", $controller);
        $this->assertStringContainsString('DP dipakai menutup bahan', $controller);
        // Papan yang sudah selesai/diserahkan menyebut alasannya, bukan "tidak bisa".
        $this->assertStringContainsString('Papan sudah selesai dikerjakan', $controller);
        $this->assertStringContainsString('Papan sudah diserahkan', $controller);
    }

    public function test_pembatalan_oleh_penjual_mencatat_pengembalian_manual(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $this->assertStringContainsString('perlu dikembalikan manual oleh admin', $controller);
        $this->assertStringContainsString("\$perluKembali = \$data['responsibility'] === 'seller'", $controller);
    }

    public function test_panel_konfirmasi_menyebut_sisa_unit(): void
    {
        $panel = $this->baca('resources/views/rental/admin-next-step.blade.php');

        $this->assertStringContainsString('RentalAvailability::class)->minimumAvailable', $panel);
        $this->assertStringContainsString('termasuk unit ini', $panel);
        $this->assertStringContainsString('Stok untuk tanggal ini habis', $panel);
    }

    /* ---------------------------------------------------------------------
       Antrean "hari ini"
       ------------------------------------------------------------------ */

    public function test_hari_ini_jadi_antrean_tersendiri(): void
    {
        $aturan = AdminQueues::rules();

        $this->assertArrayHasKey('today', $aturan);
        $this->assertSame('Hari ini', $aturan['today']['label']);
        // Bukan pil: penjumlahan pil tidak boleh menghitung unit yang sama dua kali.
        $this->assertFalse($aturan['today']['chip']);
        $this->assertTrue(! in_array('today', AdminQueues::chipKeys(), true), 'Hari ini bukan pil antrean.');
        $this->assertSame('Hari ini', AdminQueues::label('today'));

        // Kuerinya menyebut dua jenis pekerjaan yang berbeda.
        $kode = $this->baca('app/Support/AdminQueues.php');
        $this->assertStringContainsString('function today(', $kode);
        $this->assertStringContainsString('function todaySplit(', $kode);
        $this->assertStringContainsString("'serah' =>", $kode);
        $this->assertStringContainsString("'kembali' =>", $kode);
    }

    public function test_daftar_pesanan_menampilkan_panel_hari_ini(): void
    {
        $view = $this->baca('resources/views/rental/admin.blade.php');
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $this->assertStringContainsString('adm-dayqueue', $view);
        $this->assertStringContainsString('Hari ini', $view);
        $this->assertStringContainsString("route('admin.rental.orders', ['status' => 'today'])", $view);
        // Tombol cepat hanya untuk langkah yang memang boleh ditekan.
        $this->assertStringContainsString("in_array(\$journeyHariIni['action'], ['mark-handover', 'mark-return'], true)", $view);
        $this->assertStringContainsString('AdminQueues::today(12)', $controller);
        $this->assertStringContainsString('$antreanHariIni', $view);
        // Putaran 57 menambah saringan `schedule` (pengajuan ubah jadwal) ke
        // daftar yang sama; urutannya tidak penting, kehadirannya penting.
        $this->assertStringContainsString("'return_overdue', 'today', 'schedule']", $controller);
    }

    /* ---------------------------------------------------------------------
       Butir 6: reveal dibatasi
       ------------------------------------------------------------------ */

    public function test_reveal_dibatasi_delapan_kartu_lalu_tanpa_jeda(): void
    {
        $js = $this->baca('public/js/berkah-admin.js');
        $css = $this->baca('public/css/berkah-admin.css');

        $this->assertStringContainsString('if (index < 8)', $js);
        $this->assertStringContainsString("data-adm-reveal-fast", $js);
        $this->assertStringNotContainsString('Math.min(index, 12)', $js);
        $this->assertStringContainsString('[data-adm-reveal].is-in[data-adm-reveal-fast] { transition-delay: 0ms; }', $css);
    }
}
