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
        Schema::create('rental_xendit_pairing_cursors', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_event_id')->default(0);
            $table->timestamps();
        });
        DB::table('rental_xendit_pairing_cursors')->insert([
            'id' => 1, 'last_event_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Jangan hapus posisi pemindaian saat ada event yang perlu direview.
        // Penghentian penulis dan backup tetap diperlukan terhadap race DDL.
        try {
            if (DB::table('rental_xendit_webhook_events')->exists()) {
                throw new RuntimeException('Rollback cursor Xendit ditolak karena terdapat histori event.');
            }
        } catch (QueryException $error) {
            if (! XenditTableMissing::matches($error, DB::connection()->getDriverName(), 'rental_xendit_webhook_events')) {
                throw $error;
            }
        }
        Schema::dropIfExists('rental_xendit_pairing_cursors');
    }
};
