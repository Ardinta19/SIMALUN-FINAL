<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memberi nomor baru kepada pesanan lama yang `reference`-nya masih UUID.
 *
 * Sebelum putaran 41 semua pesanan memakai UUID sebagai nomor, misalnya
 * `9f1c0b1a-6f4d-4f8e-9a0b-7c2e5d1a3b44`. Sejak `App\Support\OrderReference`
 * dibuat, pesanan baru mendapat nomor yang bisa dibaca (`BK-261127-001`), dan
 * yang lama dibiarkan. Akibatnya dua pesanan di satu layar bisa tampil dengan
 * dua gaya nomor yang sangat berbeda — satu rapi, satu deretan acak.
 *
 * Aturan yang dipegang di sini:
 *
 *  1. **Tanggal nomor mengikuti tanggal pesanan dibuat**, bukan tanggal
 *     migrasi dijalankan. Tanpa ini, pesanan setahun lalu akan tampak dibuat
 *     hari ini.
 *  2. **Nomor lama tidak dihapus**, melainkan disimpan di `reference_legacy`.
 *     Struk dan pesan WhatsApp yang sudah beredar memakai nomor lama; admin
 *     harus tetap bisa mencarinya.
 *  3. **Aman dijalankan berkali-kali.** Hanya baris yang benar-benar masih
 *     UUID yang disentuh, jadi menjalankan ulang setelah proses terputus tidak
 *     merusak apa pun.
 *  4. **Tidak perlu mengunci tabel.** Setiap baris diperbarui dengan syarat
 *     nomor lamanya masih sama, sehingga pesanan baru yang masuk pada saat yang
 *     sama tidak ikut tertimpa.
 */
final class LegacyOrderReferences
{
    /**
     * Apakah kolom jejak nomor lama sudah ada?
     *
     * Pencarian ikut mencari `reference_legacy` supaya struk lama tetap bisa
     * ditemukan. Tetapi bila migrasinya belum dijalankan (kasus nyata: kode
     * diperbarui, `php artisan migrate` belum), kueri yang menyebut kolom itu
     * akan gagal dengan `Unknown column` — persis kejadian `rental_product_images`
     * pada putaran 35. Karena itu pencarian memeriksa dulu, sekali per
     * permintaan (hasilnya diingat), lalu menyertakan kolom itu hanya bila ada.
     */
    public static function hasLegacyColumn(): bool
    {
        static $ada = null;

        return $ada ??= Schema::hasTable('rental_orders') && Schema::hasColumn('rental_orders', 'reference_legacy');
    }

    /**
     * Hitung berapa pesanan yang masih memakai nomor UUID.
     *
     * Penghitungan dilakukan per potongan baris, bukan dengan `REGEXP` di SQL,
     * supaya perintah ini berperilaku sama di MySQL maupun SQLite (basis data
     * uji). Jumlah pesanan pada satu usaha jasa sewa papan tidak sampai
     * membuat ini terasa lambat.
     */
    public static function count(): int
    {
        if (! Schema::hasTable('rental_orders')) {
            return 0;
        }

        $jumlah = 0;

        DB::table('rental_orders')->select('id', 'reference')
            ->chunkById(500, function ($baris) use (&$jumlah) {
                foreach ($baris as $row) {
                    if (OrderReference::isLegacyUuid($row->reference)) {
                        $jumlah++;
                    }
                }
            });

        return $jumlah;
    }

    /**
     * Jalankan migrasi.
     *
     * @param  bool  $dryRun  hitung saja, tidak menulis apa pun
     * @param  callable(int $nomor, string $lama, string $baru):void|null  $onEach
     * @return array{diperiksa:int, diubah:int, gagal:int, contoh:array<int, array{lama:string, baru:string}>}
     */
    public static function migrate(bool $dryRun = false, ?callable $onEach = null): array
    {
        $hasil = ['diperiksa' => 0, 'diubah' => 0, 'gagal' => 0, 'contoh' => []];

        if (! Schema::hasTable('rental_orders')) {
            return $hasil;
        }

        $punyaKolomLegacy = Schema::hasColumn('rental_orders', 'reference_legacy');

        if (! $dryRun && ! $punyaKolomLegacy) {
            // Migrasi selalu membuat kolom ini lebih dulu; perintah artisan
            // bisa dipanggil pada basis data yang belum menjalankannya.
            throw new \RuntimeException('Kolom reference_legacy belum ada. Jalankan `php artisan migrate` dulu.');
        }

        DB::table('rental_orders')->select('id', 'reference', 'created_at')
            ->chunkById(200, function ($baris) use (&$hasil, $dryRun, $punyaKolomLegacy, $onEach) {
                foreach ($baris as $row) {
                    $hasil['diperiksa']++;

                    if (! OrderReference::isLegacyUuid($row->reference)) {
                        continue;
                    }

                    $lama = (string) $row->reference;
                    $hari = $row->created_at
                        ? CarbonImmutable::parse($row->created_at)->setTimezone('Asia/Jakarta')
                        : CarbonImmutable::now('Asia/Jakarta');

                    if ($dryRun) {
                        $hasil['diubah']++;
                        if (count($hasil['contoh']) < 5) {
                            $hasil['contoh'][] = ['lama' => $lama, 'baru' => OrderReference::make($hari)];
                        }

                        continue;
                    }

                    $baru = self::tulisNomorBaru((int) $row->id, $lama, $hari, $punyaKolomLegacy);

                    if ($baru === null) {
                        $hasil['gagal']++;

                        continue;
                    }

                    $hasil['diubah']++;
                    if (count($hasil['contoh']) < 5) {
                        $hasil['contoh'][] = ['lama' => $lama, 'baru' => $baru];
                    }
                    if ($onEach) {
                        $onEach($hasil['diubah'], $lama, $baru);
                    }
                }
            });

        return $hasil;
    }

    /**
     * Tulis nomor baru untuk satu baris.
     *
     * Dua pengaman: pembaruan hanya berlaku bila nomor lama masih sama (baris
     * tidak berubah sejak dibaca), dan tabrakan nomor unik dicoba ulang dengan
     * nomor berikutnya — bukan dibiarkan menggagalkan seluruh migrasi.
     */
    private static function tulisNomorBaru(int $id, string $lama, CarbonImmutable $hari, bool $punyaKolomLegacy): ?string
    {
        for ($percobaan = 0; $percobaan < 5; $percobaan++) {
            $baru = OrderReference::make($hari);

            try {
                $data = ['reference' => $baru];
                if ($punyaKolomLegacy) {
                    $data['reference_legacy'] = $lama;
                }

                $terpengaruh = DB::table('rental_orders')
                    ->where('id', $id)
                    ->where('reference', $lama)
                    ->update($data);

                if ($terpengaruh === 1) {
                    return $baru;
                }

                // Baris berubah di antara baca dan tulis (mis. dihapus admin).
                return null;
            } catch (QueryException $error) {
                if (! self::tabrakanNomorUnik($error)) {
                    throw $error;
                }
                // Nomor sudah dipakai proses lain: ulangi dengan nomor berikutnya.
            }
        }

        return null;
    }

    private static function tabrakanNomorUnik(QueryException $error): bool
    {
        $pesan = $error->getMessage();

        return str_contains($pesan, 'Duplicate entry')
            || str_contains($pesan, 'UNIQUE constraint failed')
            || str_contains($pesan, 'unique constraint');
    }
}
