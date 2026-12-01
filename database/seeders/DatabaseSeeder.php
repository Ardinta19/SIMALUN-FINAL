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
        ]);
    }
}
