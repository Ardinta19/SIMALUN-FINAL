<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Denyut penjadwal: bukti bahwa tugas otomatis benar-benar berjalan.
 *
 * Empat tugas di `routes/console.php` hanya hidup bila `php artisan
 * schedule:work` (atau cron) menyala. Kalau mati, layar tidak berubah sama
 * sekali: konfirmasi kedaluwarsa tidak dibatalkan, tenggat pelunasan tidak
 * diproses, pengingat tidak terkirim, unit lewat tanggal tidak ditutup. Data
 * terlihat normal padahal sudah salah — kegagalan paling mahal karena tidak
 * punya gejala.
 *
 * Setiap tugas menulis satu denyut ke cache sesudah (atau saat gagal). Dasbor
 * membacanya dan menampilkan umur denyut; lewat dari toleransi, kartunya
 * memberi tahu apa yang harus dijalankan. Tidak ada tabel baru, tidak ada cron
 * baru, dan tidak ada kueri tambahan di halaman pesanan.
 *
 * Cache dipakai karena isinya memang sementara: kalau cache dibersihkan,
 * yang hilang hanya riwayat "terakhir jalan" — bukan data pesanan.
 */
class ScheduleHeartbeat
{
    /** Awalan kunci cache; satu kunci per tugas. */
    public const PREFIX = 'rental:denyut:';

    /**
     * Umur simpan denyut. Dua hari cukup untuk menjawab "kapan terakhir jalan"
     * setelah penjadwal mati berhari-hari, tanpa menyimpan apa pun selamanya.
     */
    public const TTL = 172800;

    /**
     * Daftar tugas yang diawasi.
     *
     * `toleransi` = umur maksimum sebelum dianggap terlambat, sengaja lebih
     * longgar daripada jadwalnya (jadwal tiap menit, toleransi 10 menit) supaya
     * satu putaran yang meleset karena server sibuk tidak langsung memerah.
     *
     * @return array<string, array{label: string, detail: string, jadwal: string, toleransi: int}>
     */
    public static function tasks(): array
    {
        $tugas = [
            'expire-confirmations' => [
                'label' => 'Batal konfirmasi kedaluwarsa',
                'detail' => 'Unit yang tidak dikonfirmasi admin dibatalkan otomatis dan tanggalnya dilepas.',
                'jadwal' => 'tiap menit',
                'toleransi' => 600,
            ],
            'expire-payments' => [
                'label' => 'Tenggat pelunasan',
                'detail' => 'Unit yang melewati batas pelunasan diproses; masa tenggang DP juga berakhir.',
                'jadwal' => 'tiap menit',
                'toleransi' => 600,
            ],
            'remind' => [
                'label' => 'Pengingat otomatis',
                'detail' => 'Pengingat bukti bayar, pelunasan, desain, ongkos, acara lewat, dan pengembalian.',
                'jadwal' => 'tiap 5 menit',
                'toleransi' => 1200,
            ],
            'close-events' => [
                'label' => 'Penutupan otomatis',
                'detail' => 'Unit yang tidak ditandai kembali setelah masa tenggang ditutup sebagai selesai.',
                'jadwal' => 'tiap hari pukul 02.00 WIB',
                'toleransi' => 93600,
            ],
            'prune-notifications' => [
                'label' => 'Pembersihan notifikasi',
                'detail' => 'Notifikasi yang sudah dibaca dan lebih tua dari 90 hari dihapus.',
                'jadwal' => 'tiap hari pukul 03.10 WIB',
                'toleransi' => 93600,
            ],
        ];

        // Pemindai Xendit hanya diawasi bila sakelar test-mode-nya aktif:
        // memerahkannya saat fitur tertutup hanya akan melatih operator
        // mengabaikan peringatan. Begitu diaktifkan, penjadwal yang mati
        // membuat pembayaran test webhook tidak pernah masuk review/pembukuan.
        if (config('xendit.internal_worker_enabled') === true) {
            $tugas['xendit-sweep-review'] = [
                'label' => 'Pemindai kandidat Xendit',
                'detail' => 'Event webhook test yang berpasangan disiapkan sebagai kandidat pemeriksaan admin.',
                'jadwal' => 'tiap menit',
                'toleransi' => 600,
            ];
        }
        if (config('xendit.internal_booking_worker_enabled') === true
            && config('xendit.internal_booking_enabled') === true) {
            $tugas['xendit-sweep-bookings'] = [
                'label' => 'Pemindai pembukuan Xendit',
                'detail' => 'Kandidat pembayaran Xendit test diperiksa dan dicatat bila bukti cocok.',
                'jadwal' => 'tiap menit',
                'toleransi' => 600,
            ];
        }

        return $tugas;
    }

    /**
     * Jalankan pekerjaan sambil mencatat denyutnya.
     *
     * Dipakai perintah terjadwal supaya "terakhir jalan" berarti "pekerjaan
     * selesai", bukan "perintah sempat dipanggil". Bila pekerjaan melempar
     * galat, denyut tetap ditulis — beserta pesannya — lalu galat diteruskan
     * supaya penjadwal tetap mencatat kegagalannya.
     */
    public static function record(string $tugas, callable $kerja): mixed
    {
        try {
            $hasil = $kerja();
        } catch (Throwable $galat) {
            self::beat($tugas, $galat);

            throw $galat;
        }

        self::beat($tugas);

        return $hasil;
    }

    /** Tulis denyut (juga dipakai saat gagal, dengan pesan galatnya). */
    public static function beat(string $tugas, ?Throwable $galat = null): void
    {
        Cache::put(self::PREFIX.$tugas, [
            'at' => now()->toIso8601String(),
            'error' => $galat ? mb_substr(trim($galat->getMessage()), 0, 240) : null,
        ], self::TTL);
    }

    /**
     * Keadaan seluruh tugas, siap dirender.
     *
     * @return array<int, array{key: string, label: string, detail: string, jadwal: string, at: ?Carbon, umur: ?int, umur_teks: string, toleransi: int, toleransi_teks: string, state: string, error: ?string}>
     */
    public static function status(): array
    {
        $sekarang = now();
        $hasil = [];

        foreach (self::tasks() as $kunci => $definisi) {
            $denyut = Cache::get(self::PREFIX.$kunci);
            $denyut = is_array($denyut) ? $denyut : null;

            $waktu = $denyut['at'] ?? null;
            $at = $waktu === null ? null : Carbon::parse($waktu);
            $umur = $at === null ? null : max(0, (int) abs($sekarang->diffInSeconds($at)));
            $galat = $denyut['error'] ?? null;

            $hasil[] = [
                'key' => $kunci,
                'label' => $definisi['label'],
                'detail' => $definisi['detail'],
                'jadwal' => $definisi['jadwal'],
                'at' => $at,
                'umur' => $umur,
                'umur_teks' => self::ageLabel($umur),
                'toleransi' => $definisi['toleransi'],
                'toleransi_teks' => self::toleranceLabel($definisi['toleransi']),
                'state' => self::stateFor($umur, $definisi['toleransi'], $galat),
                'error' => $galat,
            ];
        }

        return $hasil;
    }

    /**
     * Ringkasan untuk lencana: berapa tugas sehat, tugas mana yang paling perlu
     * dilihat, dan apakah semuanya berjalan.
     *
     * @param  array<int, array<string, mixed>>|null  $status
     * @return array{total: int, sehat: int, bermasalah: array<int, array<string, mixed>>, utama: ?array<string, mixed>, berjalan: bool}
     */
    public static function ringkasan(?array $status = null): array
    {
        $status ??= self::status();
        $bermasalah = array_values(array_filter($status, fn (array $baris) => $baris['state'] !== 'ok'));

        // Yang paling mendesak: galat lebih dulu, lalu yang paling lama menganggur.
        usort($bermasalah, function (array $a, array $b) {
            $bobot = ['error' => 0, 'late' => 1, 'never' => 2];

            return [$bobot[$a['state']] ?? 3, -($a['umur'] ?? PHP_INT_MAX)] <=> [$bobot[$b['state']] ?? 3, -($b['umur'] ?? PHP_INT_MAX)];
        });

        return [
            'total' => count($status),
            'sehat' => count($status) - count($bermasalah),
            'bermasalah' => $bermasalah,
            'utama' => $bermasalah[0] ?? null,
            'berjalan' => $bermasalah === [],
            // Semua tugas diam = penjadwalnya yang tidak jalan. Satu tugas diam
            // sementara yang lain hidup = tugas itu sendiri yang bermasalah.
            // Dua keadaan ini butuh tindakan berbeda, jadi dibedakan di sini
            // supaya kalimat di dasbor tidak menebak.
            'semua_bermasalah' => $bermasalah !== [] && count($bermasalah) === count($status),
        ];
    }

    /**
     * Keadaan satu tugas.
     *
     * `error` hanya berlaku bila galat itu belum basi: setelah tugas berjalan
     * lagi dengan baik, denyut terbaru tidak menyimpan galat, jadi barisnya
     * kembali hijau.
     */
    public static function stateFor(?int $umur, int $toleransi, ?string $galat = null): string
    {
        if ($galat !== null && $galat !== '') {
            return 'error';
        }

        if ($umur === null) {
            return 'never';
        }

        return $umur > $toleransi ? 'late' : 'ok';
    }

    /** Umur denyut dalam bahasa manusia yang singkat. */
    public static function ageLabel(?int $detik): string
    {
        if ($detik === null) {
            return 'belum pernah tercatat';
        }

        if ($detik < 60) {
            return 'baru saja';
        }

        if ($detik < 3600) {
            return intdiv($detik, 60).' menit lalu';
        }

        if ($detik < 86400) {
            return intdiv($detik, 3600).' jam lalu';
        }

        return intdiv($detik, 86400).' hari lalu';
    }

    /** Toleransi dalam bahasa manusia, untuk kalimat peringatan. */
    public static function toleranceLabel(int $detik): string
    {
        if ($detik < 3600) {
            return intdiv($detik, 60).' menit';
        }

        return intdiv($detik, 3600).' jam';
    }
}
