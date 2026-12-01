<?php

namespace App\Console\Commands;

use App\Support\MigrationCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Periksa kesesuaian basis data dengan kode sebelum halaman dibuka.
 *
 * Gejala yang dicegah: satu migrasi tertinggal membuat halaman yang memakai
 * tabel baru langsung 500 (`Base table or view not found`), sementara halaman
 * lain baik-baik saja — sehingga mudah disalahartikan sebagai "fitur rusak".
 *
 * Perintah ini menjawab dua pertanyaan sekaligus:
 *
 *   1. migrasi mana yang belum dijalankan (`migrations` vs daftar berkas);
 *   2. tabel mana yang dibuat oleh migrasi tetapi tidak ada di basis data.
 *
 * Keluar dengan kode 1 bila ada yang tertinggal, supaya bisa dipakai di skrip
 * pemasangan (`composer run setup`, CI, atau sebelum demo).
 */
class CheckMigrations extends Command
{
    protected $signature = 'simalun:check-migrations';

    protected $description = 'Periksa migrasi yang belum dijalankan dan tabel yang belum ada di basis data';

    public function handle(): int
    {
        $folder = database_path('migrations');
        $berkas = [];

        foreach (glob($folder.'/*.php') ?: [] as $jalur) {
            $berkas[] = basename($jalur, '.php');
        }
        sort($berkas);

        try {
            DB::connection()->getPdo();
            $sudahJalan = DB::table('migrations')->pluck('migration')->all();
            $tabelAda = Schema::getTableListing();
        } catch (\Throwable $kesalahan) {
            $this->error('Basis data tidak bisa dibaca.');
            $this->line('  '.strtok($kesalahan->getMessage(), "\n"));
            $this->newLine();
            $this->line('Pastikan MySQL/MariaDB menyala dan kredensial di `.env` benar.');
            $this->line('Bila tabel `migrations` sendiri belum ada, jalankan: php artisan migrate');

            return self::FAILURE;
        }

        $belumJalan = MigrationCheck::belumJalan($berkas, $sudahJalan);

        // Tabel yang dibutuhkan kode: diambil dari berkas migrasi itu sendiri,
        // bukan dari daftar tangan yang bisa ketinggalan saat fitur baru masuk.
        $seharusnya = [];
        foreach ($berkas as $nama) {
            $isi = (string) @file_get_contents($folder.'/'.$nama.'.php');
            foreach (MigrationCheck::tabelDibuat($isi) as $tabel) {
                $seharusnya[] = $tabel;
            }
        }
        $seharusnya = array_values(array_unique($seharusnya));

        // `getTableListing()` mengembalikan nama berkualifikasi pada sebagian
        // driver ("berkah_preview_dev.rental_products") — ambil bagian akhirnya.
        $tabelAda = array_map(function ($nama) {
            $bagian = explode('.', (string) $nama);

            return end($bagian);
        }, $tabelAda);

        $hilang = MigrationCheck::tabelHilang($seharusnya, $tabelAda);

        $this->line('Migrasi   : '.count($berkas).' berkas · '.count($sudahJalan).' tercatat');
        $this->line('Tabel     : '.count($seharusnya).' seharusnya ada · '.count($tabelAda).' ditemukan');

        if ($belumJalan === [] && $hilang === []) {
            $this->info('Basis data sudah sesuai dengan kode.');

            return self::SUCCESS;
        }

        if ($belumJalan !== []) {
            $this->newLine();
            $this->warn(count($belumJalan).' migrasi belum dijalankan:');
            foreach (array_slice($belumJalan, 0, 10) as $nama) {
                $this->line('  · '.$nama);
            }
            if (count($belumJalan) > 10) {
                $this->line('  · … dan '.(count($belumJalan) - 10).' lainnya');
            }
        }

        if ($hilang !== []) {
            $this->newLine();
            $this->warn(count($hilang).' tabel belum ada di basis data:');
            foreach ($hilang as $nama) {
                $this->line('  · '.$nama);
            }
        }

        $this->newLine();
        $this->line('Perbaikan: php artisan migrate');
        $this->line('Untuk basis data pengembangan yang boleh dikosongkan: php artisan migrate:fresh --seed');

        return self::FAILURE;
    }
}
