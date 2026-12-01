<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Galeri foto papan: beberapa foto untuk satu item, dan foto yang terikat
 * ke satu warna.
 *
 * - `rental_product_variant_id` kosong berarti foto berlaku untuk semua warna
 *   (foto umum). Foto yang terikat warna hanya tampil ketika warna itu dipilih
 *   pengunjung — di katalog saat kursor berhenti di swatch, dan di halaman
 *   detail saat warna diklik.
 * - `rental_products.image_path` tidak dihapus: ia tetap dipakai sebagai foto
 *   cadangan untuk papan lama yang belum punya galeri, dan sebagai `og:image`.
 * - Foto varian lama (`rental_product_variants.image_path`) juga tetap dibaca
 *   lebih dulu oleh pemilih warna, jadi perilaku papan yang sudah ada tidak
 *   berubah sampai admin mengunggah galeri baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_product_id')->constrained('rental_products')->cascadeOnDelete();
            $table->foreignId('rental_product_variant_id')->nullable()
                ->constrained('rental_product_variants')->cascadeOnDelete();
            $table->string('path');
            // Teks alternatif ditulis admin. Kosong berarti memakai kalimat
            // bawaan "Contoh <nama papan> warna <nama warna>".
            $table->string('alt', 160)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['rental_product_id', 'sort_order']);
            $table->index(['rental_product_variant_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_product_images');
    }
};
