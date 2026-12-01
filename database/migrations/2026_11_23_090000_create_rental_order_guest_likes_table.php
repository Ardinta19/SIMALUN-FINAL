<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suka dari pengunjung tanpa akun.
 *
 * Tautan apresiasi dibagikan lewat WhatsApp kepada orang-orang yang belum tentu
 * punya akun. Sebelum ini mereka harus masuk dulu, sehingga tombol suka praktis
 * tidak terpakai. Tabel ini menyimpan satu baris per peramban (cookie
 * `bk_visitor`), sehingga tombol bisa ditekan langsung tanpa akun.
 *
 * Tabel terpisah dipilih — bukan membuat `user_id` di `rental_order_likes`
 * menjadi nullable — karena mengubah kolom yang menjadi bagian kunci asing
 * berisiko pada MySQL produksi dan akan mengunci tabel yang sedang dipakai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_order_guest_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_order_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_key', 32);
            $table->timestamps();

            // Satu peramban hanya dihitung sekali per pesanan. Kunci gabungan
            // ini juga yang membuat penekanan berulang tidak menambah angka.
            $table->unique(['rental_order_id', 'visitor_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_order_guest_likes');
    }
};
