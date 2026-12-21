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
        Schema::create('rental_xendit_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_xendit_attempt_id')->constrained('rental_xendit_attempts')->restrictOnDelete();
            $table->foreignId('session_event_id')->constrained('rental_xendit_webhook_events')->restrictOnDelete();
            $table->foreignId('payment_event_id')->constrained('rental_xendit_webhook_events')->restrictOnDelete();
            $table->enum('environment', ['test']);
            $business = $table->string('business_id', 255);
            $payment = $table->string('provider_payment_id', 128);
            $request = $table->string('provider_request_id', 128);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $business->collation('utf8mb4_bin');
                $payment->collation('utf8mb4_bin');
                $request->collation('utf8mb4_bin');
            }
            $table->unsignedInteger('amount');
            $table->char('currency', 3);
            // Belum ada jalur alokasi atau pencatatan kas otomatis.
            $table->enum('state', ['review'])->default('review');
            $table->timestamps();
            $table->unique(['environment', 'business_id', 'provider_payment_id'], 'xendit_receipt_payment_unique');
            $table->index(['rental_xendit_attempt_id', 'id'], 'xendit_receipt_attempt_index');
        });
        Schema::create('rental_xendit_receipt_captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_xendit_receipt_id')->constrained('rental_xendit_receipts')->restrictOnDelete();
            $table->enum('environment', ['test']);
            $business = $table->string('business_id', 255);
            $capture = $table->string('provider_capture_id', 128);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $business->collation('utf8mb4_bin');
                $capture->collation('utf8mb4_bin');
            }
            $table->timestamps();
            $table->unique(['environment', 'business_id', 'provider_capture_id'], 'xendit_receipt_capture_unique');
        });
    }

    public function down(): void
    {
        // Hentikan penulis dan verifikasi backup sebelum mengubah skema; DDL
        // dan pemeriksaan ini tidak menutup race terhadap penulis paralel.
        foreach (['rental_xendit_receipt_captures', 'rental_xendit_receipts'] as $name) {
            try {
                if (DB::table($name)->exists()) {
                    throw new RuntimeException('Rollback bukti Xendit ditolak karena terdapat histori.');
                }
            } catch (QueryException $error) {
                if (! XenditTableMissing::matches($error, DB::connection()->getDriverName(), $name)) {
                    throw $error;
                }
            }
        }
        Schema::dropIfExists('rental_xendit_receipt_captures');
        Schema::dropIfExists('rental_xendit_receipts');
    }
};
