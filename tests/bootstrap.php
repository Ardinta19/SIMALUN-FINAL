<?php

// PHPUnit berjalan dalam proses terpisah saat dipanggil `php artisan test`.
// Tes ini saja memerlukan ruang lebih besar daripada batas PHP 128 MB bawaan;
// server web dan perintah Artisan lainnya tidak diubah.
require_once __DIR__.'/Support/TestMemoryLimit.php';

if (! \Tests\Support\TestMemoryLimit::configure()) {
    fwrite(STDERR, "Peringatan: batas memori proses pengujian tidak dapat dinaikkan.\n");
}

require __DIR__.'/../vendor/autoload.php';
