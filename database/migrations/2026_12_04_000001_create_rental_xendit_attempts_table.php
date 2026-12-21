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
        Schema::create('rental_xendit_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_order_unit_id')->constrained()->restrictOnDelete();

            // Identitas provider bersifat case-sensitive. SQLite memakai BINARY
            // secara default; MySQL/MariaDB perlu collation eksplisit.
            $binary = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
            $reference = $table->string('reference_id', 64);
            $business = $table->string('business_id', 255);
            $session = $table->string('provider_session_id', 128)->nullable();
            if ($binary) {
                $reference->collation('utf8mb4_bin');
                $business->collation('utf8mb4_bin');
                $session->collation('utf8mb4_bin');
            }

            // Hanya test; live membutuhkan migrasi dan persetujuan tersendiri.
            $table->enum('environment', ['test']);
            $table->unsignedInteger('amount');
            $table->char('currency', 3);
            $table->enum('state', ['reserved', 'submitting', 'unknown', 'open', 'review', 'closed'])->default('reserved');
            // Model mengenkripsi nilai ini. Ia tidak boleh masuk log atau JSON.
            $table->text('checkout_url')->nullable();
            $table->timestamps();

            $table->unique('reference_id', 'xendit_attempt_reference_unique');
            $table->unique(['environment', 'business_id', 'provider_session_id'], 'xendit_attempt_session_unique');
            $table->index(['rental_order_unit_id', 'state'], 'xendit_attempt_unit_state_index');
        });
    }

    public function down(): void
    {
        // Jangan membuang histori percobaan pembayaran lewat rollback biasa.
        // Penghentian penulis dan backup tetap diperlukan untuk menghindari race.
        try {
            if (DB::table('rental_xendit_attempts')->exists()) {
                throw new RuntimeException('Rollback upaya Xendit ditolak karena terdapat riwayat.');
            }
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), 'rental_xendit_attempts')) {
                return;
            }
            throw $error;
        }

        Schema::dropIfExists('rental_xendit_attempts');
    }
};
