<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Penjaga sintaks: memastikan setiap direktif Blade yang membuka blok
 * (`@if`, `@foreach`, `@forelse`, …) punya penutup yang cocok di berkas
 * yang sama.
 *
 * Latar belakang: galat `ParseError: unexpected token "endif"` di Laravel
 * selalu berasal dari blok direktif yang tidak seimbang di satu view. Galat
 * itu baru muncul saat halaman dirender, jadi mudah lolos sampai pengguna
 * membuka halamannya. Tes ini membaca semua view lebih awal dan menunjuk
 * berkas yang bermasalah sebelum halaman mana pun dibuka.
 */
class BladeDirectiveBalanceTest extends TestCase
{
    /** Direktif pembuka blok → penutupnya. */
    private const PASANGAN = [
        'if' => 'endif',
        'unless' => 'endunless',
        'foreach' => 'endforeach',
        'forelse' => 'endforelse',
        'for' => 'endfor',
        'while' => 'endwhile',
        'switch' => 'endswitch',
        'isset' => 'endisset',
        'empty' => 'endempty',
        'error' => 'enderror',
        'auth' => 'endauth',
        'guest' => 'endguest',
        'once' => 'endonce',
        'can' => 'endcan',
        'cannot' => 'endcannot',
        'env' => 'endenv',
        'production' => 'endproduction',
        'hasSection' => 'endhasSection',
    ];

    /** Direktif tengah blok: hanya sah bila ada blok yang terbuka. */
    private const TENGAH = ['else', 'elseif', 'case', 'default', 'break', 'continue'];

    /** @return array<int, string> daftar berkas view */
    private function daftar_view(): array
    {
        $akar = base_path('resources/views');
        $berkas = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($akar));
        foreach ($iterator as $item) {
            if ($item->isFile() && substr($item->getFilename(), -10) === '.blade.php') {
                $berkas[] = $item->getPathname();
            }
        }
        sort($berkas);

        return $berkas;
    }

    /**
     * Buang bagian yang bukan direktif: komentar Blade, isi `@verbatim`,
     * dan isi blok `@php … @endphp`. Baris baru dipertahankan supaya nomor
     * baris pada pesan galat tetap menunjuk tempat yang benar.
     */
    private function siapkan(string $isi): string
    {
        $pertahankan_baris = static function (array $m): string {
            return str_repeat("\n", substr_count($m[0], "\n"));
        };

        $isi = preg_replace_callback('/\{\{--.*?--\}\}/s', $pertahankan_baris, $isi);
        $isi = preg_replace_callback('/@verbatim(.*?)@endverbatim/s', $pertahankan_baris, $isi);
        $isi = preg_replace_callback('/@php(?!\s*\().*?@endphp/s', $pertahankan_baris, $isi);

        return $isi;
    }

    /**
     * Periksa keseimbangan direktif satu potong teks Blade.
     *
     * @return array<int, string> daftar galat; kosong berarti seimbang
     */
    private function periksa(string $isi): array
    {
        $isi = $this->siapkan($isi);
        $galat = [];
        $tumpukan = [];
        $panjang = strlen($isi);

        for ($i = 0; $i < $panjang; $i++) {
            if ($isi[$i] !== '@') {
                continue;
            }

            // `@@if` adalah teks biasa yang ditampilkan, bukan direktif.
            if ($i + 1 < $panjang && $isi[$i + 1] === '@') {
                $i++;
                continue;
            }

            if (! preg_match('/\G@([A-Za-z_][A-Za-z0-9_]*)/', $isi, $cocok, 0, $i)) {
                continue;
            }

            $nama = $cocok[1];
            $baris = substr_count(substr($isi, 0, $i), "\n") + 1;
            $i += strlen($cocok[0]);

            /*
             * Blade hanya mengenali direktif yang didahului batas kata
             * (`/\B@/` pada parseToken()). Akibatnya `WIB@if($x) … @endif`
             * TIDAK dikompilasi menjadi `if (…)`: bagian `@if` tampil apa
             * adanya sebagai teks, sedangkan `@endif` tetap jadi `endif;`
             * sehingga render melempar `ParseError: unexpected token "endif"`.
             * Dulu pemeriksa ini menghitung keduanya sebagai sepasang, jadi
             * berkasnya dinyatakan seimbang padahal halamannya pasti 500.
             */
            $sebelum = $i - strlen($cocok[0]) - 1;
            $kata_sebelum = $sebelum >= 0 && preg_match('/[A-Za-z0-9_]/', $isi[$sebelum]) === 1;
            if ($kata_sebelum && (isset(self::PASANGAN[$nama]) || in_array($nama, self::TENGAH, true))) {
                $galat[] = "baris {$baris}: @{$nama} menempel langsung pada kata sebelumnya, jadi tidak dibaca Blade sebagai direktif (beri spasi)";

                continue;
            }

            // Apakah direktif ini langsung diikuti tanda kurung?
            $j = $i;
            while ($j < $panjang && ($isi[$j] === ' ' || $isi[$j] === "\t")) {
                $j++;
            }
            $punya_argumen = $j < $panjang && $isi[$j] === '(';

            if (isset(self::PASANGAN[$nama])) {
                // `@empty` tanpa kurung adalah penanda tengah `@forelse`.
                if ($nama === 'empty' && ! $punya_argumen) {
                    $puncak = end($tumpukan);
                    $puncak = $puncak === false ? null : $puncak[0];
                    if ($puncak !== 'forelse') {
                        $galat[] = "baris {$baris}: @empty di luar @forelse";
                    }
                    continue;
                }
                $tumpukan[] = [$nama, $baris];
                continue;
            }

            if (in_array($nama, self::TENGAH, true)) {
                continue;
            }

            $penutup = array_search($nama, self::PASANGAN, true);
            if ($penutup === false) {
                continue; // @include, @csrf, @section, @checked, …: bukan blok
            }

            if (empty($tumpukan)) {
                $galat[] = "baris {$baris}: @{$nama} tanpa blok yang dibuka";

                continue;
            }

            [$dibuka, $baris_buka] = array_pop($tumpukan);
            $diharapkan = self::PASANGAN[$dibuka];
            if ($nama !== $diharapkan) {
                $galat[] = "baris {$baris}: @{$nama} menutup @{$dibuka} (baris {$baris_buka}) yang seharusnya @{$diharapkan}";
            }
        }

        foreach ($tumpukan as [$nama, $baris]) {
            $galat[] = "baris {$baris}: @{$nama} dibuka tetapi tidak pernah ditutup @".self::PASANGAN[$nama];
        }

        return $galat;
    }

    public function test_pemeriksa_menangkap_direktif_tak_seimbang(): void
    {
        $rusak = "@if(\$a)\n<p>contoh</p>\n@foreach(\$b as \$c)\n@endif\n";
        $galat = $this->periksa($rusak);
        $this->assertNotFalse(count($galat) > 0, 'blok yang tertukar harus dilaporkan');

        $tanpa_penutup = "@if(\$a)\n<p>contoh</p>\n";
        $this->assertStringContainsString('tidak pernah ditutup', implode(' | ', $this->periksa($tanpa_penutup)));

        $lebih = "@endif\n";
        $this->assertStringContainsString('tanpa blok yang dibuka', implode(' | ', $this->periksa($lebih)));

        $seimbang = "@if(\$a) ya @else tidak @endif\n@forelse(\$x as \$y) isi @empty kosong @endforelse\n";
        $this->assertSame([], $this->periksa($seimbang), 'teks seimbang tidak boleh dilaporkan');
    }

    public function test_direktif_di_dalam_komentar_dan_blok_php_diabaikan(): void
    {
        $contoh = "{{-- @if(\$a) contoh --}}\n"
            ."@php\n  // @if(\$a) ini komentar PHP, bukan direktif\n  \$x = 1;\n@endphp\n"
            ."@verbatim\n@if(\$a) teks contoh @endif\n@endverbatim\n"
            ."<p>selesai</p>\n";

        $this->assertSame([], $this->periksa($contoh), 'direktif di dalam komentar/@php/@verbatim tidak dihitung');
    }

    public function test_direktif_menempel_pada_kata_dilaporkan(): void
    {
        // Kasus nyata: `WIB@if(...)` di lembar cetak dan `sewa@if($sisa)` di voucher.
        $galat = $this->periksa("<p>Dicetak 22/11/2026 WIB@if(\$u) · oleh {{\$u->name}}@endif</p>\n");
        $this->assertStringContainsString('menempel', implode(' | ', $galat));

        $rapi = "<p>Dicetak 22/11/2026 WIB @if(\$u) · oleh {{\$u->name}} @endif</p>\n";
        $this->assertSame([], $this->periksa($rapi), 'versi berspasi tidak boleh dilaporkan');
    }

    public function test_at_ganda_bukan_direktif(): void
    {
        $this->assertSame([], $this->periksa("Tulis @@if(\$a) untuk menampilkan contoh.\n"));
    }

    public function test_semua_view_blade_seimbang(): void
    {
        $berkas = $this->daftar_view();
        $this->assertNotFalse(count($berkas) >= 80, 'jumlah view mencurigakan sedikit: '.count($berkas));

        $masalah = [];
        foreach ($berkas as $jalur) {
            $galat = $this->periksa((string) file_get_contents($jalur));
            if (! empty($galat)) {
                $masalah[] = str_replace(base_path().'/', '', $jalur).' → '.implode('; ', array_slice($galat, 0, 3));
            }
        }

        $this->assertSame(
            [],
            $masalah,
            "Direktif Blade tidak seimbang (penyebab ParseError saat render):\n".implode("\n", $masalah)
        );
    }

    public function test_halaman_pesanan_harian_dan_voucher_ikut_diperiksa(): void
    {
        foreach (['rental/daily-sheet.blade.php', 'rental/return-sheet.blade.php', 'rental/vouchers.blade.php'] as $relatif) {
            $jalur = base_path('resources/views/'.$relatif);
            $this->assertTrue(is_file($jalur), $relatif.' harus ada');
            $this->assertSame([], $this->periksa((string) file_get_contents($jalur)), $relatif.' harus seimbang');
        }
    }
}
