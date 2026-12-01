<?php

namespace App\Console\Commands;

use App\Support\CatalogImport;
use App\Support\CatalogImporter;
use Illuminate\Console\Command;

/**
 * Isi katalog dari folder foto milik sendiri.
 *
 * Dua cara pakai:
 *
 *   1. **Cepat** — taruh foto di dalam folder (subfolder = kategori), jalankan
 *      `php artisan simalun:import-catalog "C:\foto" --harga=225000`. Setiap foto
 *      menjadi satu produk; namanya ditebak dari nama berkas.
 *   2. **Rapi** — jalankan `--template` lebih dulu: perintah menulis
 *      `katalog.csv` berisi semua foto dengan kolom yang bisa kamu isi di Excel
 *      (nama, ukuran, deskripsi, harga, satuan, stok, varian). Setelah itu jalankan
 *      tanpa `--template`; CSV itulah yang dibaca.
 *
 * Harga **tidak pernah** dikarang: baris tanpa harga ditolak dengan pesan yang
 * menyebut nomor barisnya. Impor aman diulang — produk dicari berdasarkan
 * (kategori, nama), foto berdasarkan path tujuan, jadi tidak ada duplikat.
 */
class ImportCatalog extends Command
{
    protected $signature = 'simalun:import-catalog
        {folder : Folder foto (absolut, atau relatif terhadap akar proyek)}
        {--manifest= : Berkas CSV; bawaan <folder>/katalog.csv bila ada}
        {--template : Tulis CSV contoh dari isi folder lalu berhenti}
        {--kategori= : Kategori untuk baris yang belum menyebutkannya}
        {--harga= : Harga untuk baris yang belum menyebutkannya (angka saja)}
        {--satuan=day : Satuan harga bawaan: day|hari atau event|acara}
        {--stok=1 : Stok bawaan}
        {--alt= : Teks alternatif untuk semua foto yang diimpor}
        {--replace : Bersihkan galeri lama produk yang diimpor sebelum menambah}
        {--dry-run : Tampilkan rencana tanpa menulis apa pun}
        {--force : Jangan minta konfirmasi}';

    protected $description = 'Isi katalog (kategori, produk, varian, galeri) dari folder foto + manifest CSV';

    public function handle(): int
    {
        $folder = (string) $this->argument('folder');
        $akar = $this->akarFolder($folder);

        if ($akar === null) {
            $this->error('Folder "'.$folder.'" tidak ditemukan.');

            return self::FAILURE;
        }

        $foto = CatalogImport::gambar($akar);

        if ($this->option('template')) {
            return $this->tulisTemplate($akar, $foto);
        }

        $satuan = CatalogImport::satuan((string) $this->option('satuan'));
        if ($satuan === null) {
            $this->error('Satuan "'.$this->option('satuan').'" tidak dikenal. Pakai day/hari atau event/acara.');

            return self::FAILURE;
        }

        $harga = CatalogImport::harga((string) $this->option('harga'));
        $manifest = $this->option('manifest') ?: null;
        if ($manifest !== null && ! is_file($manifest)) {
            $this->error('Manifest "'.$manifest.'" tidak ditemukan.');

            return self::FAILURE;
        }

        if ($manifest === null && is_file($akar.DIRECTORY_SEPARATOR.'katalog.csv')) {
            $manifest = $akar.DIRECTORY_SEPARATOR.'katalog.csv';
            $this->line('Manifest ditemukan: katalog.csv');
        }

        $importer = new CatalogImporter($akar, [
            'manifest' => $manifest,
            'kategori' => (string) $this->option('kategori'),
            'harga' => $harga,
            'satuan' => $satuan,
            'stok' => max(0, (int) $this->option('stok')),
            'alt' => (string) $this->option('alt'),
            'replace' => (bool) $this->option('replace'),
        ]);

        $rencana = $importer->rencana($manifest);

        if ($rencana['galat']) {
            $this->newLine();
            $this->error('Impor dibatalkan — ada yang perlu dibereskan dulu:');
            foreach ($rencana['galat'] as $galat) {
                $this->line('  • '.$galat);
            }
            $this->newLine();
            $this->line('Tip: jalankan --template untuk mendapatkan katalog.csv yang siap diisi.');

            return self::FAILURE;
        }

        if ($rencana['baris'] === []) {
            $this->warn('Tidak ada foto maupun baris manifest untuk diimpor.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->option('force') && ! $this->confirm(
            'Impor '.count($rencana['baris']).' produk dari '.count($foto).' foto ke katalog?',
            true
        )) {
            $this->line('Dibatalkan.');

            return self::SUCCESS;
        }

        try {
            $hasil = $importer->jalankan($dryRun, fn (string $baris) => $this->line($baris));
        } catch (\RuntimeException $e) {
            $this->newLine();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $r = $hasil['ringkasan'];
        $this->newLine();
        $this->info(($dryRun ? '[dry-run] ' : '').'Selesai: '
            .$r['baru'].' produk baru, '.$r['diperbarui'].' diperbarui, '
            .$r['kategori'].' kategori baru, '.$r['foto'].' foto, '.$r['varian'].' varian'
            .($r['galeri_lama'] ? ', '.$r['galeri_lama'].' foto lama dibersihkan' : '').'.');

        foreach ($hasil['peringatan'] as $peringatan) {
            $this->warn('  ! '.$peringatan);
        }

        if ($dryRun) {
            $this->line('Tidak ada yang ditulis. Jalankan tanpa --dry-run untuk menyimpan.');
        } else {
            $this->line('Buka /admin/katalog untuk memeriksa hasilnya.');
        }

        return self::SUCCESS;
    }

    private function akarFolder(string $folder): ?string
    {
        $kandidat = preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\)#', $folder) ? $folder : base_path($folder);

        $akar = realpath($kandidat);

        return $akar !== false && is_dir($akar) ? str_replace('\\', '/', $akar) : null;
    }

    /** @param  list<string>  $foto */
    private function tulisTemplate(string $akar, array $foto): int
    {
        if ($foto === []) {
            $this->error('Tidak ada foto (jpg/jpeg/png/webp) di '.$akar.'.');

            return self::FAILURE;
        }

        $tujuan = $akar.'/katalog.csv';

        if (is_file($tujuan) && ! $this->option('force') && ! $this->confirm('katalog.csv sudah ada. Timpa?', false)) {
            $this->line('Dibatalkan; berkas lama tidak diubah.');

            return self::SUCCESS;
        }

        // BOM UTF-8 supaya Excel membaca huruf beraksen dengan benar; pembaca
        // manifest membuangnya lagi saat file ini dipakai sebagai masukan.
        file_put_contents($tujuan, "\xEF\xBB\xBF".CatalogImport::template($foto, $akar));

        $this->info(count($foto).' foto ditemukan; template ditulis ke '.$tujuan);
        $this->line('Isi kolom harga (angka saja), lalu jalankan lagi tanpa --template.');
        $this->line('Kolom varian: Merah:#85092d;Biru:#1f6feb (boleh ditambah =foto-biru.jpg).');

        return self::SUCCESS;
    }
}
