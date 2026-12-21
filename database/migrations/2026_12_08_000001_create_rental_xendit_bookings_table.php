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
        Schema::create('rental_xendit_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_xendit_attempt_id')->unique()->constrained('rental_xendit_attempts')->restrictOnDelete();
            $table->foreignId('rental_xendit_receipt_id')->unique()->constrained('rental_xendit_receipts')->restrictOnDelete();
            $table->foreignId('rental_payment_id')->unique()->constrained('rental_payments')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Penghentian seluruh penulis dan backup diperlukan terhadap race DDL.
        try {
            if (DB::table('rental_xendit_bookings')->exists()) {
                throw new RuntimeException('Rollback pembukuan Xendit ditolak karena terdapat histori.');
            }
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), 'rental_xendit_bookings')) {
                return;
            }
            throw $error;
        }
        Schema::dropIfExists('rental_xendit_bookings');
    }
};
