<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing installations may have created cursor 2 already. Never reset
        // its position: it identifies pending records the worker must revisit.
        if (! DB::table('rental_xendit_pairing_cursors')->where('id', 2)->exists()) {
            DB::table('rental_xendit_pairing_cursors')->insert([
                'id' => 2, 'last_event_id' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Preserve worker progress even when rolling back this migration.
    }
};
