<?php

namespace App\Support;

use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalUnitScheduleRequest;

/**
 * Satu sumber definisi "apa yang menunggu admin".
 *
 * Sebelum berkas ini, aturan yang sama ditulis dua kali: di daftar pesanan
 * (`counts()` untuk pil antrean) dan di dasbor (13 penghitung di
 * `DashboardController`). Hasilnya cocok selama kedua salinan tidak disentuh,
 * tetapi satu suntingan di salah satunya cukup untuk membuat dasbor bilang 5
 * sementara pil bilang 7 — dan admin yang melihat dua angka berbeda berhenti
 * mempercayai keduanya.
 *
 * Sekarang setiap antrean punya SATU definisi kueri (`query()`), dan angka
 * turunannya dihitung dari daftar id yang sama:
 *
 *  - `counts()`  → pil antrean di daftar pesanan (urut alur kerja);
 *  - `summary()` → jumlah tugas DAN jumlah unit unik, karena satu unit bisa
 *                  masuk dua antrean sekaligus (menunggu konfirmasi + perlu
 *                  ongkos), sehingga penjumlahan pil selalu ≥ jumlah unit.
 *
 * Memo per kunci membuat satu permintaan hanya menembak satu kueri per
 * antrean, walau halaman meminta angka dan daftar unit sekaligus.
 */
class AdminQueues
{
    /**
     * Definisi semua antrean.
     *
     * `chip` menandai antrean yang tampil sebagai pil di daftar pesanan.
     * `sumber` menandai model yang dihitung: `payment` berarti satu baris =
     * satu bukti bayar (bukan unit), persis seperti yang dijanjikan labelnya.
     *
     * @return array<string, array{label: string, note: string, status: string, chip: bool, sumber?: string}>
     */
    public static function rules(): array
    {
        return [
            'pending' => [
                'label' => 'Menunggu konfirmasi',
                'note' => 'Tanggal ditahan sampai admin memutuskan',
                'status' => 'pending',
                'chip' => true,
            ],
            // Pengajuan ubah jadwal (§7.3). Diletakkan tepat sesudah
            // konfirmasi: tanggal menentukan ongkos dan jadwal kerja, jadi
            // keputusan ini mencegah pekerjaan dilakukan untuk tanggal yang
            // akhirnya ditolak.
            'schedule' => [
                'label' => 'Ubah jadwal',
                'note' => 'Pelanggan mengajukan tanggal baru',
                'status' => 'schedule',
                // Bukan pil alur: keputusan jadwal menyela alur, bukan satu
                // tahap di dalamnya. Tetap dipantau di dasbor dan bisa disaring
                // lewat daftar pesanan.
                'chip' => false,
            ],
            'design' => [
                'label' => 'Perlu desain',
                'note' => 'Belum ada pratinjau untuk pelanggan',
                'status' => 'design_initial',
                'chip' => true,
            ],
            'transport' => [
                'label' => 'Perlu ongkos',
                'note' => 'Antar atau jemput belum ditawar',
                'status' => 'transport_quote',
                'chip' => true,
            ],
            'payment' => [
                'label' => 'Bukti pembayaran',
                'note' => 'Menunggu diperiksa',
                'status' => 'payment_pending',
                'chip' => true,
                'sumber' => 'payment',
            ],
            'review' => [
                'label' => 'Tinjau manual',
                'note' => 'Pembayaran atau jadwal ditahan',
                'status' => 'review',
                'chip' => true,
            ],
            'return_overdue' => [
                'label' => 'Lewat kembali',
                'note' => 'Sudah lewat tanggal, belum ditandai',
                'status' => 'return_overdue',
                'chip' => true,
            ],
            // "Hari ini" bukan tahap alur, melainkan satu hari kerja: serah
            // terima yang jatuh tempo dan pengembalian yang sudah lewat. Dulu
            // keduanya hanya bisa ditemukan dengan menyisir dua antrean berbeda
            // (`review`/`return_overdue`) lalu membandingkan tanggal sendiri.
            // Tidak menjadi pil supaya penjumlahan pil tidak menghitung unit
            // yang sama dua kali; tampil sebagai panel tersendiri di puncak
            // daftar, dan tetap bisa disaring lewat `?status=today`.
            'today' => [
                'label' => 'Hari ini',
                'note' => 'Serah terima dan pengembalian hari ini',
                'status' => 'today',
                'chip' => false,
            ],
            // Bukan tahap alur, jadi tidak menjadi pil: pembatalan oleh penjual
            // adalah keadaan akhir yang masih perlu dilihat admin sekali.
            'seller_cancelled' => [
                'label' => 'Dibatalkan penjual',
                'note' => 'Periksa tindak lanjut',
                'status' => 'seller_cancelled',
                'chip' => false,
            ],
        ];
    }

    /** Kunci antrean yang tampil sebagai pil, urut alur kerja. */
    public static function chipKeys(): array
    {
        return array_keys(array_filter(self::rules(), fn (array $aturan) => $aturan['chip']));
    }

    /**
     * Kueri SATU antrean. Semua pemakaian angka harus lewat sini supaya
     * definisinya tidak bercabang lagi.
     */
    public static function query(string $kunci)
    {
        // Tabel pengajuan jadwal bisa belum dimigrasi (kode ditarik lebih dulu
        // daripada migrasinya). Antrean itu lalu kosong — angka 0, bukan
        // halaman 500 — dan definisi kuerinya tetap satu, di bawah.
        if ($kunci === 'schedule' && ! RentalUnitScheduleRequest::tersedia()) {
            return RentalOrderUnit::whereRaw('1 = 0');
        }

        return match ($kunci) {
            'pending' => RentalOrderUnit::where('status', 'pending'),
            'schedule' => RentalOrderUnit::whereHas('scheduleRequests', fn ($permintaan) => $permintaan->where('status', 'pending')),
            'design' => RentalOrderUnit::where('status', 'confirmed')
                ->where('progress', 'waiting')
                ->whereDoesntHave('previews'),
            'transport' => RentalOrderUnit::whereIn('status', ['pending', 'confirmed'])
                ->where(fn ($query) => $query->where('delivery_method', 'delivery')->orWhere('return_method', 'collection'))
                ->whereNull('transport_quote')
                ->whereNull('transport_approved_at'),
            'payment' => RentalPayment::where('status', 'pending'),
            'review' => RentalOrderUnit::needsPaymentReview(),
            'return_overdue' => RentalOrderUnit::where('status', 'confirmed')
                ->where('progress', 'handed_over')
                ->where('ends_on', '<', now('Asia/Jakarta')->toDateString()),
            'today' => RentalOrderUnit::where('status', 'confirmed')
                ->where(fn ($q) => $q
                    ->where(fn ($serah) => $serah->where('progress', 'ready')
                        ->where('starts_on', '<=', now('Asia/Jakarta')->toDateString()))
                    ->orWhere(fn ($kembali) => $kembali->where('progress', 'handed_over')
                        ->where('ends_on', '<=', now('Asia/Jakarta')->toDateString()))),
            'seller_cancelled' => RentalOrderUnit::where('status', 'cancelled')
                ->where('cancel_responsibility', 'seller'),
            default => throw new \InvalidArgumentException('Antrean tidak dikenal: '.$kunci),
        };
    }

    /**
     * Jumlah satu antrean yang bukan pil alur (mis. `schedule`, `today`).
     *
     * `counts()` sengaja hanya memuat pil alur — pil di daftar pesanan harus
     * tetap enam. Dasbor tetap perlu angka antrean di luar alur, dan itulah
     * yang dilayani fungsi ini. Kunci asing menghasilkan 0, bukan galat.
     */
    public static function countOf(string $kunci): int
    {
        if (! array_key_exists($kunci, self::rules())) {
            return 0;
        }

        return self::rule($kunci)['count'];
    }

    /**
     * @var array<string, array{ids: array<int, int>, count: int}>
     *
     * Memo dibersihkan middleware ResetAdminQueues pada awal dan akhir tiap
     * permintaan web, termasuk ketika terjadi exception. Kode yang membaca
     * antrean di luar permintaan web atau sesudah mengubah data dalam satu
     * permintaan harus memanggil forget() sebelum membaca lagi.
     */
    private static array $memo = [];

    /** Lupakan hasil hitung (dipakai sesudah aksi admin yang mengubah antrean). */
    public static function forget(): void
    {
        self::$memo = [];
    }

    /**
     * Id unit (atau id bukti bayar untuk antrean `payment`) plus jumlahnya.
     *
     * Satu kueri per antrean per permintaan; `count` dihitung dari hasil pluck
     * yang sama, jadi angka dan daftar tidak mungkin berbeda.
     *
     * @return array{ids: array<int, int>, count: int}
     */
    public static function rule(string $kunci): array
    {
        if (isset(self::$memo[$kunci])) {
            return self::$memo[$kunci];
        }

        $aturan = self::rules()[$kunci] ?? throw new \InvalidArgumentException('Antrean tidak dikenal: '.$kunci);
        $kolom = ($aturan['sumber'] ?? 'unit') === 'payment' ? 'rental_order_unit_id' : 'id';

        $ids = self::query($kunci)->pluck($kolom)->map(fn ($id) => (int) $id)->all();

        return self::$memo[$kunci] = ['ids' => array_values(array_unique($ids)), 'count' => count($ids)];
    }

    /**
     * Pil antrean untuk daftar pesanan: label, catatan, status filter, jumlah.
     *
     * @return array<int, array{key: string, label: string, note: string, status: string, count: int}>
     */
    public static function counts(): array
    {
        $hasil = [];

        foreach (self::chipKeys() as $kunci) {
            $aturan = self::rules()[$kunci];
            $hasil[] = [
                'key' => $kunci,
                'label' => $aturan['label'],
                'note' => $aturan['note'],
                'status' => $aturan['status'],
                'count' => self::rule($kunci)['count'],
            ];
        }

        return $hasil;
    }

    /**
     * Ringkasan angka untuk judul halaman dan dasbor.
     *
     * `tasks` = jumlah baris yang menunggu (satu bukti bayar = satu tugas).
     * `units` = jumlah unit unik di balik tugas-tugas itu. Keduanya dihitung
     * dari himpunan antrean yang sama, jadi "9 tugas pada 7 unit" selalu benar.
     *
     * @param  array<int, string>|null  $kunci  null = seluruh pil antrean
     * @return array{tasks: int, units: int}
     */
    public static function summary(?array $kunci = null): array
    {
        $kunci ??= self::chipKeys();
        $tugas = 0;
        $unit = [];

        foreach ($kunci as $satu) {
            $antrean = self::rule($satu);
            $tugas += $antrean['count'];
            $unit = array_merge($unit, $antrean['ids']);
        }

        return ['tasks' => $tugas, 'units' => count(array_unique($unit))];
    }

    /**
     * Semua nilai `?status=` yang diterima pengendali, dengan label manusia.
     *
     * Chip "Filter aktif" dulu hanya mengenal `UNIT_STATUS`, sehingga memilih
     * antrean "Bukti pembayaran" menghasilkan chip "Status: payment_pending" —
     * kunci basis data bocor ke layar.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        // Label tugas lebih dulu: untuk kunci yang sama, nama antrean
        // ("Bukti pembayaran") harus menang atas kata status yang lebih panjang
        // ("Bukti menunggu pemeriksaan") agar chip dan antrean tidak berbeda.
        return [
            'design_initial' => 'Perlu desain',
            'design_revision' => 'Revisi desain',
            'design_pending' => 'Menunggu tinjauan pelanggan',
            'transport_quote' => 'Perlu ongkos',
            'transport_approval' => 'Ongkos menunggu persetujuan',
            'payment_pending' => 'Bukti pembayaran',
            'review' => 'Tinjau manual',
            'return_overdue' => 'Lewat kembali',
            'today' => 'Hari ini',
            'schedule' => 'Ubah jadwal',
            'seller_cancelled' => 'Batal oleh penjual',
            'grace' => 'Masa tenggang DP',
        ] + RentalLabels::UNIT_STATUS;
    }

    /** Label satu nilai filter; nilai asing dikembalikan apa adanya. */
    public static function label(string $status): string
    {
        return self::labels()[$status] ?? $status;
    }

    /** True bila nilai filter itu status unit (tiga nilai), bukan tugas. */
    public static function isUnitStatus(string $status): bool
    {
        return in_array($status, RentalLabels::REAL_STATUS, true);
    }

    /**
     * Isi panel "Hari ini": unit yang harus diserahkan atau diterima kembali
     * hari ini, urut tenggat terdekat (yang paling terlambat lebih dulu).
     *
     * Urutannya ditulis di SQL, bukan di PHP, karena `rule()` hanya mengambil
     * id — dan urutan id itulah yang dipakai panel. `CASE` dipakai supaya satu
     * kueri melayani dua jenis tanggal (serah terima memakai `starts_on`,
     * pengembalian memakai `ends_on`).
     *
     * @return array<int, array{unit: RentalOrderUnit, jenis: string, tanggal: ?string, lewat: int}>
     */
    public static function today(int $batas = 12): array
    {
        return self::query('today')
            // Relasi yang dibaca `UnitJourney::for()` dimuat sekaligus: panel
            // "Hari ini" memakai jalur yang sama dengan halaman unit untuk
            // memutuskan apakah tombol cepat boleh muncul.
            ->with(['order.customer', 'payments.refunds', 'previews', 'cancellationEvents', 'transportQuoteEvents'])
            ->orderByRaw("CASE WHEN progress = 'handed_over' THEN ends_on ELSE starts_on END")
            ->orderBy('id')
            ->limit($batas)
            ->get()
            ->map(function (RentalOrderUnit $unit): array {
                $kembali = $unit->progress === 'handed_over';
                $tanggal = $kembali ? $unit->ends_on : $unit->starts_on;

                return [
                    'unit' => $unit,
                    'jenis' => $kembali ? 'kembali' : 'serah',
                    'tanggal' => $tanggal?->toDateString(),
                    // `copy()` dipakai supaya Carbon milik atribut model tidak
                    // ikut termutasi oleh `startOfDay()`.
                    'lewat' => $tanggal === null
                        ? 0
                        : (int) $tanggal->copy()->startOfDay()->diffInDays(now('Asia/Jakarta')->startOfDay(), false),
                ];
            })
            ->all();
    }

    /**
     * Pecahan antrean "hari ini" menurut jenis pekerjaannya.
     *
     * Dipakai dasbor untuk satu kalimat ("2 serah terima, 1 pengembalian")
     * tanpa menyalin syarat kuerinya. Keduanya memakai kueri `today` yang sama,
     * jadi angka gabungannya selalu sama dengan jumlah unit di panel.
     *
     * @return array{serah: int, kembali: int}
     */
    public static function todaySplit(): array
    {
        $hariIni = now('Asia/Jakarta')->toDateString();

        return [
            'serah' => self::query('today')->where('progress', 'ready')->where('starts_on', '<=', $hariIni)->count(),
            'kembali' => self::query('today')->where('progress', 'handed_over')->where('ends_on', '<=', $hariIni)->count(),
        ];
    }

    /** @return int total hal (unit atau pembayaran) yang menunggu tindakan admin */
    public static function total(array $counts): int
    {
        return array_sum(array_column($counts, 'count'));
    }
}
