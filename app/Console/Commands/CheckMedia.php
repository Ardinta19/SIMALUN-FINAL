<?php

namespace App\Console\Commands;

use App\Models\RentalAddon;
use App\Models\RentalProduct;
use App\Models\RentalProductVariant;
use App\Models\User;
use App\Support\PublicMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Periksa foto yang dirujuk basis data terhadap berkas yang benar-benar ada.
 *
 * Kasus yang dijawab: "`storage:link` bilang tautannya sudah ada, tetapi semua
 * foto di katalog tampil rusak." Penyebabnya selalu salah satu dari tiga:
 *
 *  1. `public/storage` ada tetapi menunjuk folder lain (sisa pemasangan lama,
 *     junction ke proyek lain, atau folder kosong biasa — bukan tautan);
 *  2. berkasnya memang sudah tidak ada di `storage/app/public` (record lama,
 *     foto terhapus, atau basis data disalin dari komputer lain);
 *  3. tidak ada tautan sama sekali.
 *
 * Perintah ini membedakan ketiganya dan menyebut record mana yang bermasalah,
 * sesuatu yang tidak bisa dijawab halaman galat 404.
 */
class CheckMedia extends Command
{
    protected $signature = 'media:check
        {--limit=8 : Jumlah contoh yang dicetak per masalah}
        {--strict : Peringatan (mis. tautan belum dibuat) dianggap kegagalan}';

    protected $description = 'Periksa foto katalog, warna, item tambahan, dan avatar: berkas ada, tautan storage benar';

    public function handle(): int
    {
        $galat = [];
        $peringatan = [];
        $batas = max(1, (int) $this->option('limit'));

        // ── 1. Tautan publik ────────────────────────────────────────────────
        $tautan = public_path('storage');

        $this->line('Tautan     : '.$tautan);
        if (! file_exists($tautan)) {
            $peringatan[] = 'public/storage belum ada. Jalankan: php artisan storage:link';
        } else {
            $this->line('Menunjuk   : '.(PublicMedia::tautanNyata() ?? 'tidak bisa dibaca'));
            $this->line('Jenis      : '.(PublicMedia::berupaTautan() ? 'symlink' : 'folder biasa (bukan tautan)'));

            /*
             * `tautanSiap()` diperiksa LEBIH DULU, sebelum `is_dir()`. Di
             * Windows, `is_dir()` pada symlink yang sehat bisa menjawab false;
             * kalau urutannya dibalik, tautan yang benar dilaporkan sebagai
             * galat dan perintah ini keluar dengan kode 1 tanpa sebab nyata.
             */
            if (PublicMedia::tautanSiap()) {
                $this->line('Status     : tautan ke folder yang benar');
            } elseif (PublicMedia::tautanNyata() === null) {
                $galat[] = 'public/storage ada tetapi tidak bisa dibaca — kemungkinan tautannya rusak (tujuan hilang).';
            } elseif (! is_dir($tautan)) {
                $galat[] = 'public/storage ada tetapi bukan folder yang bisa dibaca.';
            } else {
                $isi = count(glob($tautan.'/*') ?: []);
                $peringatan[] = 'public/storage TIDAK menunjuk '.PublicMedia::tautanSeharusnya().'. '
                    .($isi > 0
                        ? 'Folder itu berisi '.$isi.' berkas; periksa dulu sebelum dihapus. '
                        : 'Foldernya kosong. ')
                    .'Perbaiki: Remove-Item public\storage -Recurse -Force, lalu php artisan storage:link';
            }
        }

        // ── 2. Berkas yang dirujuk basis data ───────────────────────────────
        $rujukan = [];

        foreach (RentalProduct::query()->whereNotNull('image_path')->get(['id', 'name', 'image_path']) as $papan) {
            $rujukan[] = ['Papan', '#'.$papan->id.' '.$papan->name, (string) $papan->image_path];
        }
        foreach (RentalProductVariant::query()->whereNotNull('image_path')->get(['id', 'name', 'image_path']) as $warna) {
            $rujukan[] = ['Warna', '#'.$warna->id.' '.$warna->name, (string) $warna->image_path];
        }
        foreach (RentalAddon::query()->whereNotNull('image_path')->get(['id', 'name', 'image_path']) as $tambahan) {
            $rujukan[] = ['Tambahan', '#'.$tambahan->id.' '.$tambahan->name, (string) $tambahan->image_path];
        }
        foreach (User::query()->whereNotNull('avatar')->get(['id', 'name', 'avatar']) as $akun) {
            $rujukan[] = ['Avatar', '#'.$akun->id.' '.$akun->name, (string) $akun->avatar];
        }

        $disk = Storage::disk('public');
        $hilang = [];

        foreach ($rujukan as [$jenis, $label, $jalur]) {
            if ($jalur === '' || ! $disk->exists($jalur)) {
                $hilang[] = $jenis.' '.$label.' → '.$jalur;
            }
        }

        $this->newLine();
        $this->line('Rujukan    : '.count($rujukan).' foto di basis data');
        $this->line('Hilang     : '.count($hilang));

        foreach (array_slice($hilang, 0, $batas) as $contoh) {
            $galat[] = 'Berkas tidak ada: '.$contoh;
        }
        if (count($hilang) > $batas) {
            $this->line('             … dan '.(count($hilang) - $batas).' lainnya (pakai --limit untuk melihat lebih banyak).');
        }

        // ── 3. Ringkasan ────────────────────────────────────────────────────
        foreach ($galat as $pesan) {
            $this->error('GALAT      : '.$pesan);
        }
        foreach ($peringatan as $pesan) {
            $this->warn('PERINGATAN : '.$pesan);
        }

        $this->newLine();
        $this->line('Ringkasan  : '.count($galat).' galat, '.count($peringatan).' peringatan.');

        if ($galat === [] && $peringatan === []) {
            $this->line('Foto siap tampil. Kalau peramban masih menampilkan gambar rusak, tekan Ctrl+Shift+R.');
        } elseif ($galat === []) {
            $this->line('Berkas fotonya ada, tetapi tautan publiknya belum benar — foto tetap 404 sampai peringatan di atas diperbaiki.');
        }

        if ($galat !== []) {
            return self::FAILURE;
        }

        return ($this->option('strict') && $peringatan !== []) ? self::FAILURE : self::SUCCESS;
    }
}
