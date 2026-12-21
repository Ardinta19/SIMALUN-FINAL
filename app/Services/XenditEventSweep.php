<?php

namespace App\Services;

use App\Support\DraftDatabaseInteger;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Pemindaian terbatas yang berputar melalui event test yang belum dicocokkan.
 * Perintah/jadwal pemindai masih tertutup secara default dan tidak memproses
 * dana. Cursor hanya optimasi: crash setelah claim dapat melewatkan satu batch
 * sampai putaran berikutnya, sehingga penjadwal hidup dan monitoring wajib.
 */
final class XenditEventSweep
{
    /** @return array{scanned: int, matched: int, waiting: int, held: int, wrapped: bool} */
    public function run(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new LogicException('Batas pemindaian harus antara 1 dan 100.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pemindaian harus memulai transaksi sendiri.');
        }
        [$ids, $wrapped] = DB::transaction(function () use ($limit): array {
            $cursor = DB::table('rental_xendit_pairing_cursors')->where('id', 1)->lockForUpdate()->first();
            if (! $cursor) {
                throw new LogicException('Cursor pemindaian tidak ditemukan.');
            }
            $raw = $cursor->last_event_id;
            $after = ((string) $raw === '0') ? 0 : DraftDatabaseInteger::positive($raw);
            $ids = DB::table('rental_xendit_webhook_events')
                ->where('environment', 'test')->where('state', 'received')->where('id', '>', $after)
                ->orderBy('id')->limit($limit)->pluck('id')
                ->map(static fn ($id): int => DraftDatabaseInteger::positive($id))->all();
            $wrapped = $ids === [] && $after !== 0;
            if ($ids !== [] || $wrapped) {
                DB::table('rental_xendit_pairing_cursors')->where('id', 1)->update([
                    'last_event_id' => $ids === [] ? 0 : end($ids), 'updated_at' => now(),
                ]);
            }

            return [$ids, $wrapped];
        }, 1);

        $result = ['scanned' => count($ids), 'matched' => 0, 'waiting' => 0, 'held' => 0, 'wrapped' => $wrapped];
        foreach ($ids as $id) {
            // Tiap pasangan punya transaksi sendiri. Jangan menahan lock cursor
            // saat membaca/memverifikasi bukti atau menulis kandidat receipt.
            $outcome = app(XenditEventPairing::class)->pair($id);
            $result[$outcome]++;
        }

        return $result;
    }
}
