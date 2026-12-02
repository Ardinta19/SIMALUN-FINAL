<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan ubah jadwal oleh pelanggan.
 *
 * Sebelum ini satu-satunya cara memindahkan tanggal adalah membatalkan unit
 * (DP hangus) lalu memesan ulang — padahal acara yang bergeser adalah kejadian
 * biasa. Tabel ini menyimpan permintaan pelanggan, dan tanggal unit baru
 * berubah **setelah admin menyetujui**; nomor pesanan tetap, riwayat tercatat,
 * dan DP tidak hangus.
 *
 * Tabel terpisah, bukan kolom di `rental_order_units`: satu unit bisa mengajukan
 * lebih dari sekali (acara bergeser dua kali), dan keputusan admin beserta
 * catatannya perlu jejak sendiri. Menyimpannya di `cancellation_events` akan
 * mencampur pembatalan dengan perubahan jadwal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_unit_schedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_order_unit_id')->constrained()->cascadeOnDelete();
            $table->date('requested_starts_on');
            $table->date('requested_event_on');
            $table->date('requested_ends_on');
            $table->string('reason', 500)->nullable();
            // pending · approved · rejected
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            // Satu unit hanya boleh punya satu pengajuan yang menunggu; dijaga
            // juga di pengendali, indeks ini yang membuatnya murah diperiksa.
            $table->index(['rental_order_unit_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_unit_schedule_requests');
    }
};
