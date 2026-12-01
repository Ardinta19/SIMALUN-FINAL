<?php

namespace App\Console\Commands;

use App\Support\LegacyOrderReferences;
use Illuminate\Console\Command;

/**
 * Beri nomor baru kepada pesanan lama yang masih memakai UUID.
 *
 * Migrasi `2026_11_22_000029` sudah menjalankannya otomatis. Perintah ini ada
 * untuk dua keadaan yang tidak dicakup migrasi:
 *
 *   1. **Melihat lebih dulu.** `--dry-run` menunjukkan berapa pesanan yang akan
 *      diubah dan lima contoh nomornya, tanpa menulis apa pun. Berguna sebelum
 *      menyentuh basis data produksi.
 *   2. **Menjalankan ulang.** Bila basis data dipulihkan dari cadangan lama
 *      (yang masih UUID) atau migrasi terputus di tengah jalan, perintah ini
 *      menyelesaikan sisanya. Aman dijalankan berkali-kali: hanya baris yang
 *      benar-benar masih UUID yang disentuh.
 *
 * Nomor lama tidak dihapus; ia disimpan di `reference_legacy` supaya struk dan
 * pesan WhatsApp yang sudah beredar tetap bisa dicari.
 */
class MigrateOrderReferences extends Command
{
    protected $signature = 'simalun:migrate-references
        {--dry-run : Hitung dan tampilkan contoh tanpa mengubah apa pun}
        {--force : Jangan minta konfirmasi (untuk skrip otomatis)}';

    protected $description = 'Ganti nomor pesanan lama (UUID) menjadi nomor yang bisa dibaca, simpan nomor lama di reference_legacy';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $jumlah = LegacyOrderReferences::count();

        if ($jumlah === 0) {
            $this->info('Semua pesanan sudah memakai nomor yang bisa dibaca. Tidak ada yang perlu diubah.');

            return self::SUCCESS;
        }

        $this->line(($dryRun ? '[uji] ' : '').$jumlah.' pesanan masih memakai nomor lama (UUID).');

        if (! $dryRun && ! $this->option('force') && ! $this->confirm('Ganti nomornya sekarang? Nomor lama tetap disimpan.', true)) {
            $this->warn('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $hasil = LegacyOrderReferences::migrate($dryRun, function (int $nomor) {
            if ($nomor % 100 === 0) {
                $this->line('  … '.$nomor.' pesanan');
            }
        });

        if ($hasil['contoh'] !== []) {
            $this->newLine();
            $this->table(
                ['Nomor lama', 'Nomor baru'],
                array_map(fn (array $contoh) => [$contoh['lama'], $contoh['baru']], $hasil['contoh'])
            );
        }

        $this->newLine();

        if ($dryRun) {
            $this->info($hasil['diubah'].' pesanan akan diberi nomor baru. Tidak ada yang ditulis (--dry-run).');

            return self::SUCCESS;
        }

        $this->info('Selesai: '.$hasil['diubah'].' pesanan diberi nomor baru, '.$hasil['gagal'].' gagal.');

        if ($hasil['gagal'] > 0) {
            $this->warn('Baris yang gagal tidak diubah dan masih memakai nomor lama. Jalankan ulang perintah ini untuk mencoba lagi.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
