<?php

namespace Tests\Feature;

use App\Support\AdminQueues;
use App\Support\UnitJourney;
use Tests\TestCase;

/**
 * Putaran 57 — ubah jadwal (§7.3) dan pembaruan tanpa muat ulang halaman.
 *
 * Dua hal yang dijaga di sini, keduanya bisa rusak tanpa gelembung galat:
 *
 *  1. **Ubah jadwal** tidak boleh menyentuh hal yang tidak boleh berubah:
 *     nomor pesanan, DP, dan status unit. Yang berpindah hanya tanggal, dan
 *     hanya setelah admin memutuskan. Ketersediaan diperiksa dua kali — saat
 *     diajukan dan saat disetujui — karena stok bisa habis di antaranya.
 *  2. **Pembaruan langsung** tidak boleh berkedip, tidak boleh menghapus isian
 *     yang sedang diketik, dan tidak boleh menandai kabar sebagai dibaca hanya
 *     karena lonceng menjajakinya.
 *
 * Semua pemeriksaan di kelas ini membaca berkas (tanpa basis data), mengikuti
 * pola suite repo ini: yang diuji adalah aturan dan sambungannya, bukan
 * render halaman.
 */
class ChangeScheduleAndRealtimeTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    private function fakta(array $ganti = []): array
    {
        return array_merge([
            'status' => 'confirmed',
            'progress' => 'waiting',
            'transport_required' => false,
            'quote_state' => null,
            'days_to_start' => 20,
            'cancel_requested' => false,
            'cancel_code' => null,
            'cancel_responsibility' => null,
            'schedule_pending' => false,
            'schedule_dates' => null,
            'previews' => 0,
            'design_state' => 'none',
            'payable' => 100000,
            'net_paid' => 30000,
            'dp_min' => 10000,
            'payment_state' => 'none',
            'receipt_rejected' => false,
            'progress_state' => 'waiting',
            'rating_given' => false,
            'days_overdue' => null,
        ], $ganti);
    }

    /* ---------------------------------------------------------------------
       A. Ubah jadwal: aturan yang tidak boleh bocor
       ------------------------------------------------------------------ */

    public function test_skema_pengajuan_jadwal_menyimpan_tanggal_dan_keputusan(): void
    {
        $migrasi = $this->baca('database/migrations/2026_12_03_200000_create_rental_unit_schedule_requests.php');

        foreach ([
            'rental_unit_schedule_requests',
            'rental_order_unit_id',
            'requested_starts_on',
            'requested_event_on',
            'requested_ends_on',
            'reason',
            'status',
            'decided_by',
            'decided_at',
            'decision_note',
        ] as $kolom) {
            $this->assertStringContainsString($kolom, $migrasi);
        }

        // Satu unit hanya boleh punya satu pengajuan menunggu; indeks gabungan
        // inilah yang membuat pencarian "pengajuan menunggu" murah sekaligus
        // menegaskan bentuk datanya.
        $this->assertStringContainsString("['rental_order_unit_id', 'status']", $migrasi);
        // Tiga kemungkinan nasib pengajuan. Kolomnya string, bukan enum, supaya
        // menambah status kelak tidak butuh ALTER di MySQL lama.
        $this->assertStringContainsString("string('status', 20)->default('pending')", $migrasi);
    }

    public function test_model_pengajuan_memakai_tiga_status_dan_relasi_ke_pemutus(): void
    {
        $model = $this->baca('app/Models/RentalUnitScheduleRequest.php');

        $this->assertStringContainsString("PENDING = 'pending'", $model);
        $this->assertStringContainsString("APPROVED = 'approved'", $model);
        $this->assertStringContainsString("REJECTED = 'rejected'", $model);
        $this->assertStringContainsString('requested_starts_on', $model);
        $this->assertStringContainsString('function unit(', $model);
        $this->assertStringContainsString('function decider(', $model);
        $this->assertStringContainsString('function isPending(', $model);
        $this->assertStringContainsString('function periodLabel(', $model);
    }

    public function test_ketersediaan_mengecualikan_unit_itu_sendiri(): void
    {
        $layanan = $this->baca('app/Services/RentalAvailability.php');

        $this->assertStringContainsString('public function availableForUnit(', $layanan);
        // Unit yang sedang diajukan jadwalnya tidak boleh menghalangi dirinya:
        // tanpa pengecualian ini, setiap pengajuan selalu "habis".
        $this->assertStringContainsString("->where('id', '!=', \$unit->id)", $layanan);
        // Varian yang sama dihitung, varian lain tidak: papan biru tidak bisa
        // menggantikan papan putih yang sudah dipesan.
        $this->assertStringContainsString('stockForVariant', $layanan);
    }

    public function test_pengajuan_diperiksa_dua_kali_dan_tidak_menyentuh_dp(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $this->assertStringContainsString('public function requestSchedule(', $controller);
        $this->assertStringContainsString('public function approveSchedule(', $controller);
        $this->assertStringContainsString('public function rejectSchedule(', $controller);
        $this->assertStringContainsString('public function withdrawSchedule(', $controller);

        // Dua pemeriksaan ketersediaan: saat diajukan dan saat disetujui.
        $this->assertSame(2, substr_count($controller, 'availableForUnit('));

        // Pengajuan tidak boleh mengubah tanggal unit; yang berubah hanya baris
        // pengajuan. Karena itu `starts_on` tidak muncul sebagai kunci update
        // di dalam `requestSchedule`.
        $pengajuan = $this->potong($controller, 'public function requestSchedule(', 'public function withdrawSchedule(');
        // Tanggal unit tidak disentuh di sini: yang ditulis hanya baris
        // pengajuan, jadi tidak ada satu pun `update()` pada unitnya.
        $this->assertStringNotContainsString('$unit->update(', $pengajuan);
        $this->assertStringContainsString('RentalUnitScheduleRequest::PENDING', $pengajuan);
    }

    public function test_persetujuan_hanya_memindahkan_tanggal_dan_mencatat_riwayat(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');
        $setuju = $this->potong($controller, 'public function approveSchedule(', 'public function rejectSchedule(');

        foreach (["'starts_on'", "'event_on'", "'ends_on'"] as $kolom) {
            $this->assertStringContainsString($kolom, $setuju);
        }

        // Yang TIDAK boleh ikut berubah: uang, status, dan nomor pesanan.
        $this->assertStringNotContainsString("'rental_amount'", $setuju);
        $this->assertStringNotContainsString("'status' => 'confirmed'", $setuju);

        // Perubahan tanggal masuk riwayat supaya pelanggan melihat sebabnya,
        // bukan sekadar tanggal yang tiba-tiba berbeda.
        $this->assertStringContainsString('Jadwal diubah dari', $setuju);
        $this->assertStringContainsString('progressEvents', $controller);

        // Penolakan wajib beralasan: tanpa alasan, pelanggan tidak tahu apa
        // yang harus diperbaiki.
        $tolak = $this->potong($controller, 'public function rejectSchedule(', 'public function ');
        $this->assertStringContainsString("'note' => ['required'", $tolak);
        $this->assertStringContainsString('RentalUnitScheduleRequest::REJECTED', $tolak);
    }

    public function test_tarik_pengajuan_hanya_oleh_pemilik_dan_hanya_saat_menunggu(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');
        $tarik = $this->potong($controller, 'public function withdrawSchedule(', 'public function approveSchedule(');

        $this->assertStringContainsString('customer_id === $request->user()->id', $tarik);
        $this->assertStringContainsString('isPending()', $tarik);
    }

    /**
     * Fitur baru tidak boleh menjatuhkan halaman lama ketika migrasinya belum
     * dijalankan. Pola ini sudah dipakai repo ini (`OrderAppreciation`,
     * `LegacyOrderReferences`); tes ini memastikan pola yang sama dipakai di
     * semua tempat yang menyentuh tabel pengajuan jadwal.
     */
    public function test_tabel_pengajuan_dijaga_bila_migrasi_tertinggal(): void
    {
        $model = $this->baca('app/Models/RentalUnitScheduleRequest.php');
        $this->assertStringContainsString('public static function tersedia(): bool', $model);
        $this->assertStringContainsString("Schema::hasTable('rental_unit_schedule_requests')", $model);
        $this->assertStringContainsString('catch (Throwable)', $model);

        $unitModel = $this->baca('app/Models/RentalOrderUnit.php');
        $this->assertStringContainsString('RentalUnitScheduleRequest::tersedia()', $unitModel);

        $journey = $this->baca('app/Support/UnitJourney.php');
        $this->assertStringContainsString('RentalUnitScheduleRequest::tersedia()', $journey);

        $queues = $this->baca('app/Support/AdminQueues.php');
        $this->assertStringContainsString('RentalUnitScheduleRequest::tersedia()', $queues);
        $this->assertStringContainsString("whereRaw('1 = 0')", $queues);

        $realtime = $this->baca('app/Http/Controllers/RealtimeController.php');
        $this->assertStringContainsString('RentalUnitScheduleRequest::tersedia()', $realtime);

        $bagian = $this->baca('resources/views/rental/unit/_schedule.blade.php');
        $this->assertStringContainsString('RentalUnitScheduleRequest::tersedia()', $bagian);
    }

    public function test_pengajuan_menunggu_naik_jadi_langkah_pertama_admin(): void
    {
        $journey = UnitJourney::fromFacts($this->fakta([
            'schedule_pending' => true,
            'schedule_dates' => ['starts_on' => '2026-12-10', 'event_on' => '2026-12-11', 'ends_on' => '2026-12-12'],
        ]));

        $this->assertSame('schedule_decide', $journey['key']);
        $this->assertSame(UnitJourney::ADMIN, $journey['actor']);
        $this->assertSame('Setujui ubah jadwal', $journey['label']);
        $this->assertSame('schedule-decide', $journey['action']);
        // Tanggal menentukan ongkos dan jadwal kerja, jadi keputusan ini
        // didahulukan atas penawaran ongkos.
        $this->assertStringContainsString('10/12/2026', $journey['why']);
        $this->assertStringContainsString('Tanggal lama tetap berlaku', $journey['why']);

        // Tanpa pengajuan, aturan ongkos kembali yang berlaku.
        $tanpa = UnitJourney::fromFacts($this->fakta(['transport_required' => true, 'transport_quote' => null]));
        $this->assertSame('transport_quote', $tanpa['key']);
    }

    public function test_antrean_admin_punya_saringan_ubah_jadwal(): void
    {
        $queues = $this->baca('app/Support/AdminQueues.php');

        $this->assertStringContainsString("'schedule' =>", $queues);
        $this->assertStringContainsString("'label' => 'Ubah jadwal'", $queues);
        $this->assertStringContainsString("whereHas('scheduleRequests'", $queues);
        // Label ini yang dipakai chip daftar pesanan dan judul antrean.
        $this->assertSame('Ubah jadwal', AdminQueues::label('schedule'));
    }

    /* ---------------------------------------------------------------------
       Tampilan: bagian yang bisa dipakai, bukan teks yang menjanjikan
       ------------------------------------------------------------------ */

    public function test_halaman_unit_punya_bagian_ubah_jadwal_yang_bisa_dipakai(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');
        $bagian = $this->baca('resources/views/rental/unit/_schedule.blade.php');

        $this->assertStringContainsString("@include('rental.unit._schedule')", $unit);
        $this->assertStringContainsString("route('rental.schedule.request', \$unit)", $bagian);
        $this->assertStringContainsString("route('rental.schedule.withdraw', \$permintaanJadwal)", $bagian);
        // Tanggal lama tetap disebut selama pengajuan menunggu — pelanggan
        // tidak boleh menduga-duga tanggal mana yang sedang berlaku.
        $this->assertStringContainsString('Jadwal sekarang', $bagian);
        $this->assertStringContainsString('Selama menunggu, jadwal lama tetap dipakai', $bagian);
        // Tanpa JS, formulir tetap bekerja: hanya butuh method + csrf.
        $this->assertStringContainsString('@csrf', $bagian);
    }

    public function test_tanggal_satu_sumber_di_dua_tempat(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');
        $bagian = $this->baca('resources/views/rental/unit/_schedule.blade.php');
        $tanggal = $this->baca('resources/views/rental/unit/_dates.blade.php');

        $this->assertStringContainsString("@include('rental.unit._dates')", $unit);
        $this->assertStringContainsString("@include('rental.unit._dates')", $bagian);
        // Keduanya pembungkus yang sama: begitu admin menyetujui, keduanya
        // diperbarui oleh satu permintaan.
        $this->assertStringContainsString('data-live-dates', $unit);
        $this->assertStringContainsString('data-live-dates', $bagian);
        $this->assertStringContainsString('Pengembalian:', $tanggal);
    }

    public function test_panel_admin_menyediakan_keputusan_jadwal(): void
    {
        $panel = $this->baca('resources/views/rental/admin-next-step.blade.php');

        $this->assertStringContainsString("route('admin.rental.schedule.approve', \$permintaanJadwal)", $panel);
        $this->assertStringContainsString("route('admin.rental.schedule.reject', \$permintaanJadwal)", $panel);
        $this->assertStringContainsString('pendingScheduleRequest()', $panel);
        // Penolakan wajib beralasan di formulir, bukan hanya di server.
        $this->assertStringContainsString('name="note" maxlength="500" required', $panel);
        $this->assertStringContainsString('Alasan penolakan (wajib', $panel);
    }

    public function test_bagian_yang_sedang_berlaku_naik_dan_terbuka(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');

        // Satu peta yang menghubungkan langkah berikutnya dengan bagian halaman.
        $this->assertStringContainsString('$bagianAktif = match ($journey', $unit);
        $this->assertStringContainsString("'schedule_decide' => 'jadwal'", $unit);
        $this->assertStringContainsString("'transport_quote', 'transport_approve' => 'transport'", $unit);
        $this->assertStringContainsString("'payment_retry', 'payment_verify', 'payment_submit' => 'payment'", $unit);

        // Lipatan bagian aktif dibuka; yang lain tetap tertutup agar tidak ada
        // tujuh bagian terbuka sekaligus.
        // String bertanda kutip tunggal: kutip ganda akan membuat PHP
        // menginterpolasi `$bagianAktif` menjadi kosong.
        $this->assertStringContainsString('@if($bagianAktif === \'info\') open @endif', $unit);
        $this->assertStringContainsString('@if($bagianAktif === \'progress\') open @endif', $unit);
        // Bagian batal tidak boleh terbuka sendiri: itu tindakan merusak.
        $this->assertStringContainsString(
            '<details class="unit-section" id="cancel-{{ $unit->id }}" @if($errors->has(\'cancel\')) open @endif>',
            $unit
        );

        // Navigasi memakai daftar yang sama dan menandai bagian aktif.
        $this->assertStringContainsString('$bagianUnit = array_values(array_filter([', $unit);
        $this->assertStringContainsString('aria-current="true"', $unit);
    }

    /**
     * Halaman unit adalah satu berkas panjang: variabel yang dipakai di atas
     * tetapi diisi di bawah menghasilkan "Undefined variable" saat render —
     * persis yang terjadi pada `$bagianAktif` (navigasi lompat memakainya
     * sebelum blok `@php` yang menghitungnya). Tes ini memastikan urutannya,
     * bukan hanya keberadaannya.
     */
    public function test_variabel_halaman_unit_diisi_sebelum_dipakai(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');

        $isiJourney = strpos($unit, '$journey = \\App\\Support\\UnitJourney::for(');
        $isiBagian = strpos($unit, '$bagianAktif = match ($journey');
        $pakaiBagian = strpos($unit, '$bagianUnit = array_values(');

        $this->assertNotFalse($isiJourney);
        $this->assertNotFalse($isiBagian);
        $this->assertNotFalse($pakaiBagian);

        $this->assertLessThan($pakaiBagian, $isiJourney, '$journey harus dihitung sebelum navigasi memakainya.');
        $this->assertLessThan($pakaiBagian, $isiBagian, '$bagianAktif harus dihitung sebelum navigasi memakainya.');
        // `$bagianAktif` juga dipakai untuk membuka lipatan; itu setelahnya.
        $this->assertLessThan(strpos($unit, '@if($bagianAktif === \'info\') open @endif'), $isiBagian);
    }

    public function test_journey_menautkan_pengajuan_ke_bagian_jadwal(): void
    {
        $journey = $this->baca('resources/views/rental/_journey.blade.php');

        $this->assertStringContainsString("@case('schedule-decide')", $journey);
        $this->assertStringContainsString('href="#jadwal-{{ $unit->id }}"', $journey);
    }

    /* ---------------------------------------------------------------------
       B. Judul notifikasi: satu sumber
       ------------------------------------------------------------------ */

    public function test_notifikasi_menambahkan_langkah_dari_journey(): void
    {
        $layanan = $this->baca('app/Services/RentalNotifications.php');

        $this->assertStringContainsString('private function denganLangkah(', $layanan);
        $this->assertStringContainsString('UnitJourney::for($unit)', $layanan);
        $this->assertStringContainsString('UnitJourney::customerLabel($journey)', $layanan);
        $this->assertStringContainsString("' Langkah berikutnya: '", $layanan);
        // Judul tetap menyebut peristiwa; yang ditambahkan hanya kalimat
        // penutup berisi langkah penerimanya.
        $this->assertStringContainsString('new RentalUpdate($order->id, $title, $this->denganLangkah($message, $unit, \'admin\')', $layanan);
        $this->assertStringContainsString("new RentalUpdate(\$order->id, \$title, \$this->denganLangkah(\$message, \$unit, 'customer')", $layanan);
    }

    /* ---------------------------------------------------------------------
       C. Pembaruan tanpa muat ulang halaman
       ------------------------------------------------------------------ */

    public function test_titik_akhir_json_ringan_tersedia_untuk_kedua_peran(): void
    {
        $routes = $this->baca('routes/web.php');
        $controller = $this->baca('app/Http/Controllers/RealtimeController.php');

        $this->assertStringContainsString("->name('realtime.notifications')", $routes);
        $this->assertStringContainsString("->name('realtime.unit')", $routes);
        $this->assertStringContainsString("->name('realtime.admin-unit')", $routes);
        $this->assertStringContainsString("route('admin.realtime.admin-unit', \$u)", $this->baca('resources/views/rental/admin-detail.blade.php'));

        $this->assertStringContainsString('public function notifications(Request $request)', $controller);
        $this->assertStringContainsString('unreadNotifications()->count()', $controller);
        // Membaca daftar bukan tindakan: penjajakan tidak boleh menandai
        // kabar sebagai dibaca.
        $this->assertStringNotContainsString('markAsRead', $controller);

        // Unit hanya untuk pemiliknya; admin punya titik akhir sendiri.
        $this->assertStringContainsString('customer_id === $request->user()->id, 403', $controller);
        $this->assertStringContainsString('public function adminUnit(', $controller);
    }

    public function test_sidik_jari_unit_memakai_nilai_yang_terbaca(): void
    {
        $controller = $this->baca('app/Http/Controllers/RealtimeController.php');

        $this->assertStringContainsString('private function versi(', $controller);
        $this->assertStringContainsString('sha1(implode(', $controller);
        foreach (['$unit->status', '$unit->progress', '$unit->starts_on', '$unit->previews->count()', '$unit->payments->count()'] as $nilai) {
            $this->assertStringContainsString($nilai, $controller);
        }
        // Versi tidak boleh hanya `updated_at`: kolom itu berubah karena
        // suntingan yang tidak ditampilkan, dan setiap perubahan seperti itu
        // akan memicu penggantian HTML tanpa alasan.
        $this->assertStringNotContainsString('$unit->updated_at->toIso8601String()', $controller);
    }

    public function test_lapisan_realtime_dipasang_di_kedua_kerangka(): void
    {
        $pelanggan = $this->baca('resources/views/catalog/layout.blade.php');
        $admin = $this->baca('resources/views/layouts/admin.blade.php');
        $lapisan = $this->baca('resources/views/layouts/component/_realtime.blade.php');

        $this->assertStringContainsString("@include('layouts.component._realtime')", $pelanggan);
        $this->assertStringContainsString("@include('layouts.component._realtime')", $admin);

        $this->assertStringContainsString('id="bk-realtime-config"', $lapisan);
        $this->assertStringContainsString("'notifUrl' => route('realtime.notifications')", $lapisan);
        $this->assertStringContainsString('bk-realtime.js', $lapisan);
        // Hanya untuk pengguna yang sudah masuk: tamu tidak punya notifikasi.
        $this->assertStringContainsString('@auth', $lapisan);
    }

    /**
     * `@json` bukan sekadar `<?php echo json_encode(…) ?>`: Laravel memecah
     * isinya pada **setiap koma** (`compileJson` memisahkan argumen dan opsi
     * flag). Array yang ditulis langsung — apalagi yang multi-baris — karena
     * itu menghasilkan PHP tak seimbang dan halaman 500 dengan pesan
     * "Unclosed '[' on line … does not match ')'". Konfigurasi karena itu
     * disusun di `@php` lalu dicetak dengan `json_encode` biasa.
     */
    public function test_json_blade_tidak_diberi_koma(): void
    {
        $bermasalah = [];

        foreach (['*.blade.php', '*/*.blade.php', '*/*/*.blade.php', '*/*/*/*.blade.php'] as $pola) {
            foreach (glob(base_path('resources/views').'/'.$pola) ?: [] as $jalur) {
                $bermasalah = array_merge($bermasalah, $this->periksaJsonBlade($jalur));
            }
        }

        $this->assertSame([], $bermasalah, 'Direktif @json memuat koma: '."\n".implode("\n", $bermasalah));

        // Konfigurasi lapisan realtime memakai jalur yang aman: disusun di
        // `@php`, dicetak dengan `json_encode`.
        $lapisan = $this->baca('resources/views/layouts/component/_realtime.blade.php');
        // Contoh direktif dengan placeholder tiga titik di komentar blok PHP
        // dapat disalahbaca oleh sebagian language server sebagai kode.
        $this->assertStringNotContainsString('@json([...])', $lapisan);
        $this->assertStringContainsString('$rtConfig = [', $lapisan);
        $this->assertStringContainsString('json_encode($rtConfig, JSON_UNESCAPED_SLASHES', $lapisan);
        $this->assertStringNotContainsString('<script type="application/json" id="bk-realtime-config">@json', $lapisan);
    }

    /** @return array<int, string> */
    private function periksaJsonBlade(string $jalur): array
    {
        $isi = (string) file_get_contents($jalur);
        $temuan = [];
        $offset = 0;

        while (($pos = strpos($isi, '@json(', $offset)) !== false) {
            $mulai = $pos + strlen('@json(');
            $dalam = 0;
            $koma = false;
            $panjang = strlen($isi);

            for ($i = $mulai; $i < $panjang; $i++) {
                $huruf = $isi[$i];
                if ($huruf === '(' || $huruf === '[') $dalam++;
                if ($huruf === ')' || $huruf === ']') {
                    if ($dalam === 0) break;          // penutup direktif
                    $dalam--;
                }
                // Koma di kedalaman berapa pun tetap dipecah oleh
                // `compileJson`, jadi yang dicari bukan koma tingkat atas.
                if ($huruf === ',') $koma = true;
            }

            if ($koma) {
                $baris = substr_count(substr($isi, 0, $pos), "\n") + 1;
                $temuan[] = str_replace(base_path().'/', '', $jalur).':'.$baris;
            }

            $offset = $mulai;
        }

        return $temuan;
    }

    public function test_skrip_menghormati_tab_tersembunyi_dan_isian_yang_sedang_diketik(): void
    {
        $js = $this->baca('public/js/bk-realtime.js');

        // Satu-satunya muat ulang adalah tombol yang ditekan pengguna di strip
        // "ada pembaruan lain" — tidak ada muat ulang otomatis di jalur
        // penjajakan, karena itulah yang membuat halaman berkedip.
        $this->assertSame(1, substr_count($js, 'location.reload'), 'Muat ulang hanya boleh satu, dipicu klik.');
        $this->assertStringContainsString("button.textContent = 'Segarkan tampilan';", $js);
        $this->assertStringNotContainsString('window.location =', $js);

        $this->assertStringContainsString("document.visibilityState === 'hidden'", $js);
        $this->assertStringContainsString("addEventListener('visibilitychange'", $js);
        $this->assertStringContainsString('function formBusy(', $js);
        $this->assertStringContainsString("matches(':focus-within')", $js);
        $this->assertStringContainsString('data-live-pending', $js);

        // Dihentikan saat formulir dikirim, dijalankan lagi sesudahnya.
        $this->assertStringContainsString("addEventListener('submit'", $js);
        $this->assertStringContainsString('setTimeout(start, 8000)', $js);

        // Penggantian memakai animasi lembut, bukan kedipan.
        $this->assertStringContainsString('is-updated', $js);
        $this->assertStringContainsString('prefers-reduced-motion', $js);
    }

    public function test_lencana_lonceng_ada_di_pelanggan_dan_admin(): void
    {
        $topbar = $this->baca('resources/views/layouts/component/admin/_topbar.blade.php');
        $nav = $this->baca('resources/views/catalog/customer-navigation.blade.php');
        $radial = $this->baca('resources/views/layouts/component/customer/_radial_customer.blade.php');

        foreach ([$topbar, $nav, $radial] as $berkas) {
            $this->assertStringContainsString('data-live-notif-count', $berkas);
        }

        // Angka nol berarti lencana tersembunyi, bukan "0" yang menetap.
        $this->assertStringContainsString('hidden', $topbar);
        $this->assertStringContainsString('data-live-notif-label', $topbar);
    }

    public function test_daftar_notifikasi_menerima_baris_baru_tanpa_muat_ulang(): void
    {
        $pelanggan = $this->baca('resources/views/roles/customer/notifications.blade.php');
        $admin = $this->baca('resources/views/roles/admin/notifications.blade.php');
        $baris = $this->baca('resources/views/layouts/component/_realtime_item.blade.php');

        $this->assertStringContainsString('data-live-notif-list', $pelanggan);
        $this->assertStringContainsString('data-live-notif-list', $admin);
        // Baris lama dan baris baru memakai satu partial, jadi mustahil ada dua
        // rupa untuk kabar yang sama: `data-notif-id` tinggal di partial itu.
        $this->assertStringContainsString("@include('layouts.component._realtime_item'", $pelanggan);
        $this->assertStringContainsString("@include('layouts.component._realtime_item'", $admin);
        $this->assertStringContainsString('data-notif-id', $baris);
        $this->assertStringContainsString('bk-inbox-item', $baris);
        $this->assertStringContainsString('adm-notif', $baris);
        $this->assertStringContainsString('role', $baris);
    }

    public function test_kotak_masuk_realtime_menjaga_filter_dan_paginasi(): void
    {
        $pelanggan = $this->baca('resources/views/roles/customer/notifications.blade.php');
        $admin = $this->baca('resources/views/roles/admin/notifications.blade.php');
        $js = $this->baca('public/js/bk-realtime.js');

        $this->assertStringContainsString("\$notifications->currentPage() === 1", $pelanggan);
        $this->assertStringContainsString("! \$adaFilter && \$notifications->currentPage() === 1", $admin);
        $this->assertStringContainsString('data-live-notif-empty', $pelanggan);
        $this->assertStringContainsString('data-live-notif-empty', $admin);
        $this->assertStringContainsString('seenNotifications.has(item.id)', $js);
        $this->assertStringNotContainsString('parseInt(item.id', $js);
    }

    /**
     * Pita "ada pembaruan lain" harus duduk di kartu unit yang berubah, dan
     * menutupnya tidak boleh ikut menghapus pita di unit lain.
     */
    public function test_pita_pembaruan_melekat_pada_unit_yang_berubah(): void
    {
        $js = $this->baca('public/js/bk-realtime.js');
        $unit = $this->baca('resources/views/rental/unit.blade.php');

        // Titik awal tahap dibaca dari DOM, supaya perubahan pertama setelah
        // halaman dibuka tetap dibandingkan dengan tahap yang sedang tampil.
        $this->assertStringContainsString("data-live-unit=\"{{ \$unit->id }}\" data-live-key=\"{{ \$journey['key'] }}\"", $unit);
        $this->assertStringContainsString("querySelectorAll('[data-live-unit][data-live-key]')", $js);

        // Simpulnya lokal: menutup satu pita tidak menghapus pita unit lain.
        $this->assertStringContainsString('kotak.parentNode.removeChild(kotak)', $js);
        $this->assertStringNotContainsString('stripNode', $js);

        // Pita ditempel di dalam kartu, bukan melayang menutupi navigasi.
        $this->assertStringContainsString('scope.insertBefore(kotak, scope.firstChild)', $js);
    }

    /**
     * Tidak ada tombol yang pasti berujung galat: setelah papan diserahkan,
     * persetujuan jadwal tidak ditawarkan lagi ke admin, dan pelanggan diberi
     * jalan keluar (menarik pengajuannya), bukan menunggu jawaban yang tak
     * akan datang.
     */
    public function test_tidak_ada_jalan_buntu_setelah_unit_selesai(): void
    {
        $panel = $this->baca('resources/views/rental/admin-next-step.blade.php');
        $jadwal = $this->baca('resources/views/rental/unit/_schedule.blade.php');

        $this->assertStringContainsString('@if($unit->bolehUbahJadwal())', $panel);
        $this->assertStringContainsString('Tolak pengajuan supaya tidak', $panel);

        $this->assertStringContainsString('@if($permintaanJadwal && ! $bolehAjukanJadwal)', $jadwal);
        $this->assertStringContainsString("route('rental.schedule.withdraw', \$permintaanJadwal)", $jadwal);
    }

    public function test_halaman_unit_dan_panel_admin_ikut_bergerak(): void
    {
        $unit = $this->baca('resources/views/rental/unit.blade.php');
        $admin = $this->baca('resources/views/rental/admin-detail.blade.php');

        $this->assertStringContainsString("@section('realtime_units'", $unit);
        $this->assertStringContainsString("@section('realtime_units'", $admin);
        foreach ([$unit, $admin] as $halaman) {
            $this->assertStringContainsString("@section('realtime_units'){!! json_encode(", $halaman);
            $this->assertStringContainsString('JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT', $halaman);
        }
        $controller = $this->baca('app/Http/Controllers/RealtimeController.php');
        $this->assertStringNotContainsString('optional($pratinjau?->status)', $controller);
        $this->assertStringNotContainsString('optional($pembayaran?->status)', $controller);
        $this->assertStringNotContainsString('optional($pembayaran?->amount)', $controller);

        $this->assertStringContainsString('data-live-unit="{{ $unit->id }}"', $unit);
        $this->assertStringContainsString('data-live-journey', $unit);
        $this->assertStringContainsString('data-live-unit="{{ $unit->id }}"', $admin);
        $this->assertStringContainsString('data-live-nextstep', $admin);
    }

    /* ------------------------------------------------------------------ */

    private function potong(string $isi, string $awal, string $akhir): string
    {
        $mulai = strpos($isi, $awal);
        $this->assertNotFalse($mulai, 'Penanda awal tidak ditemukan: '.$awal);
        $selesai = $akhir === '' ? false : strpos($isi, $akhir, $mulai + strlen($awal));

        return $selesai === false ? substr($isi, $mulai) : substr($isi, $mulai, $selesai - $mulai);
    }
}
