<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            // Katalog contoh hanya terisi bila database/seeders/foto berisi foto;
            // tanpa foto, seeder ini melewati dirinya sendiri.
            CatalogSeeder::class,
            // Voucher uji, instruksi pembayaran demo lokal, dan alamat customer
            // demo. Seeder ini menjaga dirinya sendiri: hanya local/testing
            // pada database uji, dan tidak menimpa isian admin yang sudah ada.
            LocalDemoContentSeeder::class,
        ]);
    }
}
