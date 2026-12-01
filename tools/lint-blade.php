<?php

/**
 * Periksa sintaks semua view Blade tanpa membuka satu halaman pun.
 * ---------------------------------------------------------------------------
 * Pakai:
 *   php tools/lint-blade.php
 *
 * Kenapa ada:
 *   Galat seperti `ParseError: unexpected token "endif"` baru terlihat saat
 *   halaman dirender, jadi halaman yang jarang dibuka bisa 500 berhari-hari.
 *   Pemeriksa regex di `tests/Feature/BladeDirectiveBalanceTest.php` menangkap
 *   blok yang tidak seimbang, tetapi ia hanya meniru cara Blade membaca
 *   direktif. Skrip ini memakai **BladeCompiler asli** dari aplikasi lalu
 *   menjalankan `php -l` pada hasil kompilasinya — persis yang dieksekusi PHP
 *   saat render.
 *
 *   Contoh yang lolos pemeriksa regex tetapi gagal di sini:
 *     WIB@if(auth()->user()) … @endif
 *   Blade hanya mengenali direktif yang didahului batas kata, sehingga `@if`
 *   tampil sebagai teks sementara `@endif` tetap menjadi `endif;` → parse error.
 *
 * Keluar dengan kode 1 bila ada berkas bermasalah, 0 bila semua bersih.
 */

$akar = dirname(__DIR__);

// Autoload bisa ditimpa lewat env supaya skrip ini juga bisa diuji tanpa
// `vendor/` (dipakai oleh harness pemeriksa di lingkungan pengembangan).
$jalurAutoload = getenv('SIMALUN_LINT_AUTOLOAD') ?: $akar.'/vendor/autoload.php';
if (! is_file($jalurAutoload)) {
    fwrite(STDERR, "vendor/autoload.php tidak ditemukan.\n"
        ."Jalankan `composer install` lebih dulu, atau set SIMALUN_LINT_AUTOLOAD\n"
        ."ke berkas autoload lain yang menyediakan Illuminate\\View\\Compilers\\BladeCompiler.\n");
    exit(2);
}
require $jalurAutoload;

/*
 * Komponen `<x-…>` diselesaikan lewat container aplikasi (butuh boot penuh).
 * Yang diperiksa di sini sintaks PHP hasil kompilasi direktif, jadi tahap itu
 * dilewati — tag komponen sendiri tidak pernah menghasilkan `endif` nyasar.
 */
class SimaLunLintBladeCompiler extends Illuminate\View\Compilers\BladeCompiler
{
    protected function compileComponentTags($value)
    {
        return $value;
    }
}

$folderView = $akar.'/resources/views';
$folderSementara = sys_get_temp_dir().'/simalun-blade-lint-'.getmypid();
@mkdir($folderSementara, 0777, true);

$compiler = new SimaLunLintBladeCompiler(new Illuminate\Filesystem\Filesystem(), $folderSementara);

$berkas = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folderView, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $item) {
    if ($item->isFile() && substr($item->getFilename(), -10) === '.blade.php') {
        $berkas[] = $item->getPathname();
    }
}
sort($berkas);

/*
 * Uji dulu apakah `php -l` benar-benar bisa dipanggil dari sini. Sebagian
 * pembungkus PHP (mis. build WASM) punya PHP_BINARY yang tidak menerima
 * argumen; tanpa uji ini semua berkas akan dilaporkan bermasalah.
 */
// Bisa diarahkan ke biner PHP lain (mis. saat PHP_BINARY berupa pembungkus).
$binariPhp = getenv('SIMALUN_LINT_PHP') ?: PHP_BINARY;
$bisaLintSendiri = function_exists('exec') && $binariPhp !== '';
if ($bisaLintSendiri) {
    $contoh = $folderSementara.'/contoh.php';
    file_put_contents($contoh, "<?php echo 1;\n");
    $keluaranContoh = [];
    $kodeContoh = 0;
    exec(escapeshellarg($binariPhp).' -l '.escapeshellarg($contoh).' 2>&1', $keluaranContoh, $kodeContoh);
    $bisaLintSendiri = strpos(implode("\n", $keluaranContoh), 'No syntax errors') !== false;
    @unlink($contoh);
    if (! $bisaLintSendiri) {
        fwrite(STDERR, "Catatan: `php -l` tidak bisa dipanggil dari proses ini;\n"
            ."hasil kompilasi hanya ditulis ke folder sementara tanpa diperiksa.\n"
            ."Jalankan `php -l <berkas>` manual bila perlu.\n\n");
    }
}
$bermasalah = [];

foreach ($berkas as $jalur) {
    $relatif = str_replace($akar.'/', '', $jalur);
    $namaSementara = $folderSementara.'/'.preg_replace('/[^a-z0-9]+/', '_', strtolower($relatif)).'.php';

    try {
        $hasil = $compiler->compileString((string) file_get_contents($jalur));
    } catch (Throwable $e) {
        $bermasalah[$relatif] = 'kompilasi Blade gagal: '.$e->getMessage();

        continue;
    }

    file_put_contents($namaSementara, $hasil);

    if (! $bisaLintSendiri) {
        continue; // dikompilasi saja; `php -l` dijalankan manual di luar
    }

    $keluaran = [];
    $kode = 0;
    exec(escapeshellarg($binariPhp).' -l '.escapeshellarg($namaSementara).' 2>&1', $keluaran, $kode);
    $teks = implode("\n", $keluaran);

    // `php -l` menulis "No syntax errors detected" saat bersih; kode keluarnya
    // tidak selalu 0 pada beberapa pembungkus PHP, jadi teksnya yang dipercaya.
    if (strpos($teks, 'No syntax errors') === false) {
        $bermasalah[$relatif] = trim(str_replace($namaSementara, $relatif, $teks));
    }
}

// Bersihkan berkas sementara.
foreach (glob($folderSementara.'/*.php') ?: [] as $sisa) {
    @unlink($sisa);
}
@rmdir($folderSementara);

if ($bermasalah === []) {
    echo count($berkas)." view dikompilasi, tidak ada galat sintaks.\n";
    exit(0);
}

echo count($berkas)." view dikompilasi, ".count($bermasalah)." bermasalah:\n\n";
foreach ($bermasalah as $relatif => $pesan) {
    echo '- '.$relatif."\n  ".str_replace("\n", "\n  ", $pesan)."\n";
}
exit(1);
