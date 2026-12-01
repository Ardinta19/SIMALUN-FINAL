<?php

namespace Database\Seeders;

use App\Support\CatalogImport;
use App\Support\CatalogImporter;
use Illuminate\Database\Seeder;

/**
 * Katalog contoh untuk pengembangan.
 *
 * Sumbernya folder `database/seeders/foto/` (subfolder = kategori). Bila di
 * dalamnya ada `katalog.csv`, harga dan nama dibaca dari sana — sama seperti
 * impor produksi. Tanpa CSV, dipakai harga contoh Rp 150.000/hari yang **hanya
 * untuk data pengembangan**; jangan dipakai sebagai harga jual.
 *
 * Folder yang kosong tidak dianggap kesalahan: seeder dilewati dengan pesan,
 * sehingga `php artisan db:seed` tetap aman di mesin yang belum punya foto.
 */
class CatalogSeeder extends Seeder
{
    public const HARGA_CONTOH = 150000;

    public function run(): void
    {
        $akar = database_path('seeders'.DIRECTORY_SEPARATOR.'foto');

        if (! is_dir($akar) || CatalogImport::gambar($akar) === []) {
            $this->command?->warn('CatalogSeeder dilewati: belum ada foto di database/seeders/foto.'
                .' Pastikan branch sudah ter-update (git pull) — folder foto dan katalog.csv ikut di repo.');

            return;
        }

        $manifest = $akar.DIRECTORY_SEPARATOR.'katalog.csv';
        $punyaManifest = is_file($manifest);

        if (! $punyaManifest) {
            $this->command?->warn('Tanpa katalog.csv: harga contoh Rp '.number_format(self::HARGA_CONTOH, 0, ',', '.')
                .'/hari dipakai untuk data pengembangan saja.');
        }

        $importer = new CatalogImporter($akar, [
            'manifest' => $punyaManifest ? $manifest : null,
            'harga' => $punyaManifest ? null : self::HARGA_CONTOH,
            'satuan' => 'day',
            'stok' => 1,
        ]);

        try {
            $hasil = $importer->jalankan(false, fn (string $baris) => $this->command?->line($baris));
        } catch (\Throwable $e) {
            $this->command?->error('Impor katalog contoh gagal: '.$e->getMessage());

            return;
        }

        $r = $hasil['ringkasan'];
        $this->command?->info('Katalog: '.$r['baru'].' produk baru, '.$r['diperbarui'].' diperbarui, '
            .$r['foto'].' foto, '.$r['varian'].' varian, '.$r['kategori'].' kategori baru.');

        foreach ($hasil['peringatan'] as $peringatan) {
            $this->command?->warn('  ! '.$peringatan);
        }
    }
}
