<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Infrastruktur yang belum terhubung ke route demo lama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_demo_payment_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('rental_order_units')->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            // Simpan digest saja. Token asli tidak boleh disimpan pada baris ini.
            $table->char('token_digest', 64)->unique();
            $table->unsignedInteger('amount');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            // Kaitan unik untuk mengenali permintaan yang sudah dibukukan.
            $table->foreignId('payment_id')->nullable()->unique()->constrained('rental_payments')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'expires_at'], 'demo_link_unit_expiry_idx');
        });
    }

    public function down(): void
    {
        // Jangan menghapus jejak pemakaian tanpa prosedur dan backup terpisah.
        if (Schema::hasTable('rental_demo_payment_links') && DB::table('rental_demo_payment_links')->exists()) {
            throw new RuntimeException('Rollback tautan demo ditolak karena terdapat riwayat.');
        }

        Schema::dropIfExists('rental_demo_payment_links');
    }
};
