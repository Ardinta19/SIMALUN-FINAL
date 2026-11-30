<?php

namespace App\Console\Commands;

use App\Support\SitemapAudit;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Periksa peta situs sebelum didaftarkan ke mesin pencari.
 *
 * Alat pemeriksa di luar (Search Console, validator daring) hanya bisa
 * mengatakan "3 error" tanpa memberi tahu URL mana — dan untuk situs lokal
 * alat itu bahkan tidak bisa menjangkau alamatnya. Perintah ini menjawab
 * pertanyaan yang sama dari dalam aplikasi: alamat mana yang tidak absolut,
 * mana yang ganda, mana yang tidak membalas 200, dan mana yang justru
 * dilarang `robots.txt`.
 */
class CheckSitemap extends Command
{
    protected $signature = 'sitemap:check
        {--basis= : Alamat dasar pembanding (bawaan: APP_URL)}
        {--no-fetch : Hanya periksa bentuk XML, tanpa membuka setiap URL}
        {--strict : Peringatan dianggap kegagalan (kode keluar 1)}';

    protected $description = 'Periksa peta situs: alamat absolut, duplikat, lastmod, status setiap URL, dan aturan robots.txt';

    public function handle(): int
    {
        $basis = rtrim((string) ($this->option('basis') ?: config('app.url')), '/');
        $galat = [];

        /*
         * Pemeriksaan ini memuat papan dari basis data. Kalau MySQL/MariaDB
         * belum menyala, kegagalannya mudah disalahartikan sebagai "sitemap
         * rusak" — padahal yang perlu dinyalakan adalah servernya. Beri jalan
         * keluar yang jelas, bukan tumpukan QueryException.
         */
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $kesalahan) {
            $this->error('Basis data tidak bisa dihubungi.');
            $this->line('  '.strtok($kesalahan->getMessage(), "\n"));
            $this->newLine();
            $this->line('Nyalakan MySQL/MariaDB lalu jalankan ulang perintah ini.');
            $this->line('Panduan langkah demi langkah: docs/MULAI-LOKAL.md');
            $this->line('Catatan: `php artisan test` tidak terpengaruh — pengujian memakai SQLite di memori.');

            return self::FAILURE;
        }

        $respons = $this->minta('/sitemap.xml');
        $xml = (string) $respons->getContent();
        $status = $respons->getStatusCode();

        $this->line('Peta situs : '.$basis.'/sitemap.xml');
        $this->line('Respons    : HTTP '.$status.' · '.number_format(strlen($xml)).' bita');

        if ($status !== 200) {
            $this->error('Peta situs tidak membalas 200, jadi isinya tidak bisa diperiksa.');

            return self::FAILURE;
        }

        $tipe = strtolower((string) $respons->headers->get('Content-Type'));
        if (! str_contains($tipe, 'xml')) {
            $galat[] = 'Content-Type bukan XML ('.$tipe.'). Perayap akan menolak berkas ini.';
        }

        $hasil = SitemapAudit::periksa($xml, $basis);
        $galat = array_merge($galat, $hasil['galat']);
        $peringatan = $hasil['peringatan'];

        $this->newLine();
        $this->line('Isi        : '.count($hasil['url']).' URL');

        // robots.txt: URL yang terdaftar tetapi dilarang hanya akan menghasilkan
        // "URL tidak diizinkan" di Search Console, bukan halaman terindeks.
        $larangan = $this->laranganRobots();
        $baris = [];
        $fetch = ! $this->option('no-fetch');

        foreach ($hasil['url'] as $entri) {
            $lokasi = parse_url($entri['loc']);
            $jalur = ($lokasi['path'] ?? '/').(isset($lokasi['query']) ? '?'.$lokasi['query'] : '');
            $catatan = [];
            $kode = null;

            foreach ($larangan as $awalan) {
                if ($awalan !== '' && str_starts_with($jalur, $awalan)) {
                    $catatan[] = 'dilarang robots.txt ('.$awalan.')';
                    break;
                }
            }

            if ($fetch) {
                $jawab = $this->minta($jalur);
                $kode = $jawab->getStatusCode();

                if ($kode === 404) {
                    $galat[] = $entri['loc'].' membalas 404.';
                    $catatan[] = 'tidak ditemukan';
                } elseif ($kode >= 500) {
                    $galat[] = $entri['loc'].' membalas '.$kode.'.';
                    $catatan[] = 'galat server';
                } elseif ($kode >= 300 && $kode < 400) {
                    $tujuan = (string) $jawab->headers->get('Location');
                    $peringatan[] = $entri['loc'].' dialihkan ke '.($tujuan !== '' ? $tujuan : 'alamat lain').'.';
                    $catatan[] = 'dialihkan';
                } elseif ($kode !== 200) {
                    $peringatan[] = $entri['loc'].' membalas '.$kode.'.';
                }
            }

            if ($entri['lastmod'] === null) {
                $catatan[] = 'tanpa lastmod';
            }

            $baris[] = [$jalur, $kode === null ? '—' : (string) $kode, implode('; ', $catatan) ?: 'ok'];
        }

        if ($baris !== []) {
            $this->newLine();
            $this->table(['Jalur', 'HTTP', 'Catatan'], $baris);
        }

        foreach ($galat as $pesan) {
            $this->error('GALAT     : '.$pesan);
        }
        foreach ($peringatan as $pesan) {
            $this->warn('PERINGATAN: '.$pesan);
        }

        $this->newLine();
        $this->line('Ringkasan : '.count($galat).' galat, '.count($peringatan).' peringatan.');

        if ($galat !== []) {
            return self::FAILURE;
        }

        return ($this->option('strict') && $peringatan !== []) ? self::FAILURE : self::SUCCESS;
    }

    /** Jalankan permintaan internal tanpa keluar dari proses. */
    private function minta(string $jalur)
    {
        return app(Kernel::class)->handle(Request::create($jalur, 'GET'));
    }

    /**
     * Awalan jalur yang ditutup robots.txt. Hanya `Disallow:` yang dibaca;
     * `Allow:` diabaikan karena berkas ini memakai satu `Allow: /` di puncak.
     *
     * @return array<int, string>
     */
    private function laranganRobots(): array
    {
        /*
         * Dibaca dari berkas, bukan lewat permintaan internal: `public/robots.txt`
         * dilayani server web sebelum permintaan sampai ke Laravel, sehingga
         * kernel hanya akan membalas 404 untuk jalur itu.
         */
        $berkas = public_path('robots.txt');
        if (! is_file($berkas)) {
            return [];
        }

        $larangan = [];
        foreach (preg_split('/\R/', (string) file_get_contents($berkas)) ?: [] as $baris) {
            if (preg_match('/^\s*Disallow:\s*(\S*)/i', $baris, $cocok) === 1) {
                $jalur = trim($cocok[1]);
                if ($jalur !== '' && $jalur !== '/') {
                    $larangan[] = $jalur;
                }
            }
        }

        return $larangan;
    }
}
