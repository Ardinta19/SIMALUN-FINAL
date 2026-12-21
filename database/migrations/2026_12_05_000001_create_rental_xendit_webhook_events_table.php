<?php

use App\Support\XenditTableMissing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_xendit_webhook_events', function (Blueprint $table) {
            $table->id();
            // Belum mendukung live; perlu desain/validasi environment terpisah.
            $table->enum('environment', ['test']);
            $table->string('event_name', 100);
            $business = $table->string('business_id', 255);
            $fingerprint = $table->char('body_sha256', 64);
            // Hanya petunjuk pencarian, bukan bukti pembayaran. Payload tetap
            // harus diautentikasi dan dicocokkan ulang sebelum dipakai.
            $reference = $table->string('session_reference_id', 64)->nullable();
            $payment = $table->string('provider_payment_id', 128)->nullable();
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $business->collation('utf8mb4_bin');
                $fingerprint->collation('utf8mb4_bin');
                $reference->collation('utf8mb4_bin');
                $payment->collation('utf8mb4_bin');
            }
            // Body mentah dapat berisi informasi pribadi; model mengenkripsi.
            // longText menampung ekspansi ciphertext untuk body sampai 64 KiB.
            $table->longText('payload');
            $table->enum('state', ['received', 'review', 'processed'])->default('received');
            $table->timestamps();
            $table->unique(['environment', 'body_sha256'], 'xendit_event_exact_body_unique');
            $table->index(['state', 'id'], 'xendit_event_state_index');
            $table->index(['environment', 'business_id', 'provider_payment_id', 'event_name'], 'xendit_event_payment_lookup');
        });
    }

    public function down(): void
    {
        // Tidak membuktikan aman dari penulis/DDL paralel; hentikan penulis dan
        // verifikasi backup sebelum perubahan skema apa pun.
        try {
            if (DB::table('rental_xendit_webhook_events')->exists()) {
                throw new RuntimeException('Rollback event Xendit ditolak karena terdapat histori.');
            }
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), 'rental_xendit_webhook_events')) {
                return;
            }
            throw $error;
        }

        Schema::dropIfExists('rental_xendit_webhook_events');
    }
};
