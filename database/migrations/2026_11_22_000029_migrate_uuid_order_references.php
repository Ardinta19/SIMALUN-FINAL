<?php

use App\Support\LegacyOrderReferences;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor pesanan lama (UUID) diganti nomor yang bisa dibaca.
 *
 * Latar belakang: `rental_orders.reference` dulu berisi UUID. Sejak
 * `App\Support\OrderReference` dibuat, pesanan baru memakai `BK-261127-001`,
 * tetapi pesanan lama tetap UUID — dua gaya nomor di satu daftar.
 *
 * Yang dilakukan migrasi ini:
 *
 *   1. menambah kolom `reference_legacy` (nomor lama, boleh kosong);
 *   2. memberi nomor baru kepada setiap pesanan yang masih UUID, dengan
 *      tanggal nomor mengikuti `created_at` pesanan itu (bukan tanggal migrasi);
 *   3. menyimpan nomor lama di `reference_legacy` supaya struk dan pesan
 *      WhatsApp yang sudah beredar tetap bisa dicari admin.
 *
 * Nomor lama **tidak dihapus**. Bila suatu saat perlu kembali, `down()`
 * mengembalikan nomor lama dan membuang kolom jejaknya.
 *
 * Aman dijalankan pada basis data yang belum punya pesanan sama sekali, dan
 * aman dijalankan ulang (`php artisan migrate:refresh` tidak menggandakan
 * nomor, karena hanya baris berbentuk UUID yang disentuh).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rental_orders')) {
            return;
        }

        if (! Schema::hasColumn('rental_orders', 'reference_legacy')) {
            Schema::table('rental_orders', function (Blueprint $table) {
                // Panjang 36 = panjang UUID. Unik karena nomor lama pun unik;
                // indeks ini yang membuat pencarian nomor lama tetap cepat.
                $table->string('reference_legacy', 36)->nullable()->unique()->after('reference');
            });
        }

        LegacyOrderReferences::migrate();
    }

    public function down(): void
    {
        if (! Schema::hasTable('rental_orders') || ! Schema::hasColumn('rental_orders', 'reference_legacy')) {
            return;
        }

        // Kembalikan nomor lama sebelum kolomnya dibuang. Nomor baru yang
        // terlanjur dipakai di struk tidak dihapus dari jejak: baris yang tidak
        // punya nomor lama dibiarkan apa adanya.
        DB::table('rental_orders')
            ->whereNotNull('reference_legacy')
            ->orderBy('id')
            ->each(function ($row) {
                try {
                    DB::table('rental_orders')
                        ->where('id', $row->id)
                        ->update(['reference' => $row->reference_legacy, 'reference_legacy' => null]);
                } catch (\Illuminate\Database\QueryException $error) {
                    if (str_contains($error->getMessage(), 'Duplicate entry')) {
                        // Nomor lama sudah dipakai baris lain (nomor baru dibuat
                        // manual setelah migrasi). Biarkan nomor barunya.
                        return;
                    }
                    throw $error;
                }
            });

        Schema::table('rental_orders', function (Blueprint $table) {
            $table->dropUnique(['reference_legacy']);
            $table->dropColumn('reference_legacy');
        });
    }
};
