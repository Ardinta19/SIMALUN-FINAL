<?php

namespace App\Support;

use App\Models\RentalCategory;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalProductImage;
use App\Models\RentalProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mesin impor katalog: folder foto (+ manifest CSV) → kategori, produk, varian,
 * dan galeri di basis data.
 *
 * Dipakai dua tempat supaya aturannya tidak bercabang:
 *   - `php artisan simalun:import-catalog` (impor nyata / produksi),
 *   - `CatalogSeeder` (data contoh untuk pengembangan).
 *
 * Sifat pentingnya: **idempoten**. Nama folder/berkas menentukan path tujuan
 * foto, dan produk dicari berdasarkan (kategori, nama). Menjalankan impor dua
 * kali menambah harga/nama, tetapi tidak menggandakan produk maupun foto.
 */
final class CatalogImporter
{
    /** @var array<string, mixed> */
    private array $opsi;

    /**
     * @param  array<string, mixed>  $opsi  kategori, harga, satuan, stok, alt, replace
     */
    public function __construct(private readonly string $akar, array $opsi = [])
    {
        $this->opsi = $opsi + [
            'kategori' => '',
            'harga' => null,
            'satuan' => 'day',
            'stok' => 1,
            'alt' => '',
            'replace' => false,
        ];
    }

    public function akar(): string
    {
        return $this->akar;
    }

    /** @return list<string> */
    public function foto(): array
    {
        return CatalogImport::gambar($this->akar);
    }

    /** Manifest bawaan: `<folder>/katalog.csv`. */
    public function manifestBawaan(): string
    {
        return rtrim($this->akar, '/\\').DIRECTORY_SEPARATOR.'katalog.csv';
    }

    /**
     * Susun rencana impor tanpa menyentuh basis data.
     *
     * @return array{baris: list<array<string, mixed>>, galat: list<string>}
     */
    public function rencana(?string $manifest = null): array
    {
        $foto = $this->foto();
        $galat = [];

        if ($foto === [] && ! is_file((string) $manifest)) {
            return ['baris' => [], 'galat' => ['Tidak ada foto di folder '.$this->akar.'.']];
        }

        $baris = is_file((string) $manifest)
            ? $this->dariManifest((string) $manifest)
            : $this->dariFolder($foto);

        $bersih = [];
        foreach ($baris as $row) {
            $nomor = $row['baris'];

            $nama = trim((string) $row['nama']) !== '' ? trim((string) $row['nama']) : CatalogImport::judul($row['berkas'][0] ?? 'tanpa-nama');
            $kategori = trim((string) $row['kategori']) !== '' ? trim((string) $row['kategori']) : (string) ($this->opsi['kategori'] ?: 'Katalog');
            $harga = $row['harga'] !== null ? (int) $row['harga'] : ($this->opsi['harga'] !== null ? (int) $this->opsi['harga'] : null);
            $satuan = $row['satuan'] ?: (string) $this->opsi['satuan'];

            // Baris boleh tanpa foto produk bila semua fotonya terikat warna —
            // sembilan produk Jumbo/Akrilik/Flowerbox/Gelombang/Mirror memang
            // begitu: kolom `berkas` kosong, foto ada di kolom `varian`.
            $punyaFoto = $row['berkas'] !== [];
            foreach ($row['varian'] as $satu) {
                if (! empty($satu['berkas'])) {
                    $punyaFoto = true;
                }
            }

            if (! $punyaFoto) {
                $galat[] = "baris {$nomor}: tidak ada berkas foto.";
            }

            foreach ($row['berkas'] as $jalur) {
                if (! is_file($jalur)) {
                    $galat[] = "baris {$nomor}: foto \"".CatalogImport::relatif($jalur, $this->akar).'" tidak ditemukan.';
                }
            }

            foreach ($row['varian'] as $satu) {
                if (! empty($satu['berkas']) && ! is_file($satu['berkas'])) {
                    $galat[] = "baris {$nomor} ({$nama}): foto warna {$satu['name']} tidak ditemukan ("
                        .CatalogImport::relatif($satu['berkas'], $this->akar).').';
                }
            }

            if ($harga === null) {
                $galat[] = "baris {$nomor} ({$nama}): harga belum diisi — isi kolom harga di manifest atau pakai --harga.";
            }

            if ($satuan === null) {
                $galat[] = "baris {$nomor} ({$nama}): satuan harga harus day/hari atau event/acara.";
            }

            $bersih[] = [
                'baris' => $nomor,
                'berkas' => $row['berkas'],
                'kategori' => $kategori,
                'nama' => $nama,
                'ukuran' => trim((string) $row['ukuran']) ?: null,
                'deskripsi' => trim((string) $row['deskripsi']) ?: null,
                'harga' => (int) ($harga ?? 0),
                'satuan' => (string) ($satuan ?: 'day'),
                'stok' => max(0, $row['stok'] !== null ? (int) $row['stok'] : (int) $this->opsi['stok']),
                'varian' => $row['varian'],
                'stok_varian' => $row['stok_varian'] ?? [],
            ];
        }

        // Dua baris dengan nama+kategori sama akan saling menimpa; lebih baik
        // ditolak dengan jelas daripada hasilnya bergantung urutan berkas.
        $terlihat = [];
        foreach ($bersih as $row) {
            $kunci = function_exists('mb_strtolower')
                ? mb_strtolower($row['kategori'].'|'.$row['nama'])
                : strtolower($row['kategori'].'|'.$row['nama']);
            if (isset($terlihat[$kunci])) {
                $saran = is_file((string) $manifest)
                    ? 'Beri nama berbeda di CSV jika produknya berbeda, atau gabungkan foto dalam satu baris dengan pemisah | jika produknya sama.'
                    : 'Nama ditebak dari berkas dan nomor urut di akhir dibuang. Gunakan --template lalu beri nama berbeda di CSV untuk produk terpisah, atau gabungkan foto dengan pemisah | untuk produk yang sama.';
                $galat[] = "nama \"{$row['nama']}\" muncul dua kali di kategori \"{$row['kategori']}\" (baris {$terlihat[$kunci]} dan {$row['baris']}). ".$saran;
            }
            $terlihat[$kunci] = $row['baris'];
        }

        return ['baris' => $bersih, 'galat' => $galat];
    }

    /** @return list<array<string, mixed>> */
    private function dariManifest(string $berkas): array
    {
        $hasil = [];

        foreach (CatalogImport::bacaManifest((string) file_get_contents($berkas)) as $row) {
            $jalur = [];
            foreach (explode('|', (string) $row['berkas']) as $satu) {
                $satu = trim($satu);
                if ($satu === '') {
                    continue;
                }
                $jalur[] = preg_match('#^([A-Za-z]:[\\\\/]|/)#', $satu) ? $satu : $this->akar.DIRECTORY_SEPARATOR.$satu;
            }

            // Stok per warna: `2|4|1`, urutannya sejajar dengan kolom varian.
            $stokVarian = array_map(
                fn ($angka) => trim((string) $angka) === '' ? null : max(0, (int) $angka),
                explode('|', (string) ($row['stok_varian'] ?? ''))
            );

            $varian = [];
            foreach (CatalogImport::varian((string) $row['varian']) as $posisi => $satu) {
                $satu['berkas'] = $satu['berkas'] !== null
                    ? $this->akar.DIRECTORY_SEPARATOR.$satu['berkas']
                    : null;
                $satu['stok'] = $stokVarian[$posisi] ?? null;
                $varian[] = $satu;
            }

            $hasil[] = [
                'baris' => (int) $row['baris'],
                'berkas' => $jalur,
                'kategori' => (string) $row['kategori'],
                'nama' => (string) $row['nama'],
                'ukuran' => (string) $row['ukuran'],
                'deskripsi' => (string) $row['deskripsi'],
                'harga' => CatalogImport::harga((string) $row['harga']),
                'satuan' => CatalogImport::satuan((string) $row['satuan']),
                'stok' => trim((string) $row['stok']) === '' ? null : (int) $row['stok'],
                'varian' => $varian,
                'stok_varian' => $stokVarian,
            ];
        }

        return $hasil;
    }

    /**
     * Tanpa manifest: setiap foto menjadi satu produk; subfolder menjadi
     * kategori; nama diambil dari nama berkas.
     *
     * @param  list<string>  $foto
     * @return list<array<string, mixed>>
     */
    private function dariFolder(array $foto): array
    {
        $hasil = [];

        foreach ($foto as $indeks => $berkas) {
            $relatif = CatalogImport::relatif($berkas, $this->akar);

            $hasil[] = [
                'baris' => $indeks + 1,
                'berkas' => [$berkas],
                'kategori' => (string) (CatalogImport::kategoriDari($relatif) ?? ''),
                'nama' => CatalogImport::judul($berkas),
                'ukuran' => '',
                'deskripsi' => '',
                'harga' => null,
                'satuan' => null,
                'stok' => null,
                'varian' => [],
                'stok_varian' => [],
            ];
        }

        return $hasil;
    }

    /**
     * Tulis semua rencana ke basis data (atau hanya laporkan bila $dryRun).
     *
     * @param  callable(string): void  $catat
     * @return array{ringkasan: array<string, int>, peringatan: list<string>}
     */
    public function jalankan(bool $dryRun, callable $catat): array
    {
        $rencana = $this->rencana($this->opsi['manifest'] ?? null);

        if ($rencana['galat']) {
            throw new \RuntimeException(implode(PHP_EOL, $rencana['galat']));
        }

        $ringkasan = ['kategori' => 0, 'baru' => 0, 'diperbarui' => 0, 'foto' => 0, 'varian' => 0, 'galeri_lama' => 0];
        $peringatan = [];

        foreach ($rencana['baris'] as $row) {
            $kategori = RentalCategory::where('name', $row['kategori'])->first();
            $produk = $kategori
                ? RentalProduct::where('rental_category_id', $kategori->id)->where('name', $row['nama'])->first()
                : null;

            $tanda = $produk ? '[ubah]' : '[baru]';
            $catat($tanda.' '.$row['nama'].' — '.$row['kategori'].' — Rp'.number_format($row['harga'], 0, ',', '.')
                .'/'.($row['satuan'] === 'day' ? 'hari' : 'acara').' — '.count($row['berkas']).' foto'
                .($row['varian'] ? ' + '.count($row['varian']).' varian' : ''));

            if ($dryRun) {
                $ringkasan[$produk ? 'diperbarui' : 'baru']++;
                continue;
            }

            DB::transaction(function () use ($row, $produk, &$ringkasan, &$peringatan) {
                $kategori = RentalCategory::firstOrCreate(['name' => $row['kategori']], ['is_active' => true]);
                if ($kategori->wasRecentlyCreated) {
                    $ringkasan['kategori']++;
                }

                $produk = $produk ? RentalProduct::lockForUpdate()->find($produk->id) : null;

                $data = [
                    'rental_category_id' => $kategori->id,
                    'name' => $row['nama'],
                    'size' => $row['ukuran'],
                    'description' => $row['deskripsi'],
                    'base_price' => $row['harga'],
                    'price_unit' => $row['satuan'],
                    'stock' => $row['stok'],
                    'is_active' => true,
                ];

                if ($produk) {
                    // Stok yang sedang menahan tanggal tidak boleh diturunkan
                    // diam-diam lewat impor — sama seperti aturan di panel admin.
                    $menahan = RentalOrderUnit::where('rental_product_id', $produk->id)
                        ->whereIn('status', RentalOrderUnit::RESERVING_STATUSES)
                        ->exists();

                    if ($menahan && $row['stok'] < $produk->stock) {
                        $data['stock'] = $produk->stock;
                        $peringatan[] = $row['nama'].': stok tetap '.$produk->stock.' karena masih ada pesanan yang menahan tanggal.';
                    }

                    $produk->update($data);
                    $ringkasan['diperbarui']++;
                } else {
                    $produk = RentalProduct::create($data);
                    $ringkasan['baru']++;
                }

                if ($this->opsi['replace']) {
                    $ringkasan['galeri_lama'] += $this->bersihkanGaleri($produk);
                }

                $urut = (int) RentalProductImage::where('rental_product_id', $produk->id)->max('sort_order');

                foreach ($row['berkas'] as $berkas) {
                    $ringkasan['foto'] += $this->simpanFoto($produk, $berkas, null, ++$urut, $peringatan);
                }

                $urutVarian = (int) RentalProductVariant::where('rental_product_id', $produk->id)->max('sort_order');
                $adaStokVarian = false;

                foreach ($row['varian'] as $varian) {
                    $hasil = RentalProductVariant::firstOrCreate(
                        ['rental_product_id' => $produk->id, 'name' => $varian['name']],
                        [
                            'color' => $varian['color'],
                            // Tanpa `stok_varian`, tiap warna mewarisi stok produk:
                            // papan tiga warna tetap tiga unit, bukan sembilan.
                            // Dengan `stok_varian`, tiap warna punya stok sendiri
                            // dan stok produk dijumlahkan dari situ.
                            'stock' => max(0, (int) ($varian['stok'] ?? $row['stok'] ?? $this->opsi['stok'])),
                            'sort_order' => ++$urutVarian,
                            'is_active' => true,
                        ]
                    );

                    if ($varian['stok'] !== null) {
                        $adaStokVarian = true;
                        $hasil->update(['stock' => (int) $varian['stok']]);
                    }

                    if (! $hasil->wasRecentlyCreated) {
                        $hasil->update(['color' => $varian['color']]);
                    } else {
                        $ringkasan['varian']++;
                    }

                    if (! empty($varian['berkas'])) {
                        if (is_file($varian['berkas'])) {
                            $ringkasan['foto'] += $this->simpanFoto($produk, $varian['berkas'], $hasil->id, ++$urut, $peringatan);
                        } else {
                            $peringatan[] = $row['nama'].': foto warna '.$varian['name'].' tidak ditemukan ('.basename($varian['berkas']).').';
                        }
                    }
                }

                // Stok produk mengikuti jumlah stok warna supaya angka di kartu
                // katalog sama dengan yang benar-benar bisa disewa.
                if ($adaStokVarian) {
                    $total = (int) RentalProductVariant::where('rental_product_id', $produk->id)->sum('stock');
                    if ($total !== (int) $produk->stock) {
                        $produk->update(['stock' => $total]);
                    }
                }
            });
        }

        if (! $dryRun) {
            try {
                Audit::log('rental.catalog.import', null, after: $ringkasan, summary: 'Impor katalog dari '.basename($this->akar));
            } catch (\Throwable) {
                // Audit bersifat catatan; kegagalannya tidak boleh membatalkan impor
                // yang datanya sudah tersimpan.
            }
        }

        return ['ringkasan' => $ringkasan, 'peringatan' => $peringatan];
    }

    /** @param  list<string>  $peringatan */
    private function simpanFoto(RentalProduct $produk, string $berkas, ?int $varianId, int $urut, array &$peringatan): int
    {
        $bytes = CatalogImport::optimalkan($berkas);
        $ekstensi = $bytes !== null ? 'jpg' : strtolower(pathinfo($berkas, PATHINFO_EXTENSION));
        $tujuan = 'catalog/photos/'.$produk->id.'-'.CatalogImport::slug($produk->name).'-'
            .CatalogImport::slug(pathinfo($berkas, PATHINFO_FILENAME)).'.'.$ekstensi;

        $ada = RentalProductImage::where('rental_product_id', $produk->id)->where('path', $tujuan)->first();
        if ($ada) {
            if ($ada->rental_product_variant_id !== $varianId) {
                $ada->update(['rental_product_variant_id' => $varianId]);
            }

            return 0;
        }

        if ($bytes === null) {
            $isi = @file_get_contents($berkas);
            if ($isi === false) {
                $peringatan[] = $produk->name.': foto '.basename($berkas).' tidak bisa dibaca.';

                return 0;
            }
            $bytes = $isi;
            $peringatan[] = $produk->name.': GD tidak tersedia, foto disalin apa adanya ('.basename($berkas).').';
        }

        Storage::disk(PublicMedia::DISK)->put($tujuan, $bytes);

        RentalProductImage::create([
            'rental_product_id' => $produk->id,
            'rental_product_variant_id' => $varianId,
            'path' => $tujuan,
            'alt' => trim((string) $this->opsi['alt']) ?: null,
            'sort_order' => $urut,
        ]);

        return 1;
    }

    private function bersihkanGaleri(RentalProduct $produk): int
    {
        $foto = RentalProductImage::where('rental_product_id', $produk->id)->get();
        $jumlah = 0;

        foreach ($foto as $satu) {
            if (str_starts_with($satu->path, 'catalog/photos/') && ! RentalProductImage::where('path', $satu->path)->where('id', '!=', $satu->id)->exists()) {
                Storage::disk(PublicMedia::DISK)->delete($satu->path);
            }
            $satu->delete();
            $jumlah++;
        }

        return $jumlah;
    }
}
