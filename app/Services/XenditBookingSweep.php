<?php

namespace App\Services;

use App\Support\DraftDatabaseInteger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Antrean pembukuan TEST yang berputar; ditutup default, bukan kesiapan live. */
final class XenditBookingSweep
{
    /** @return array{scanned: int, booked: int, duplicate: int, held: int, wrapped: bool} */
    public function run(int $limit = 50): array
    {
        if (config('xendit.internal_booking_worker_enabled') !== true || config('xendit.internal_booking_enabled') !== true) {
            throw new LogicException('Pemindaian pembukuan Xendit belum diaktifkan.');
        }
        if ($limit < 1 || $limit > 100) {
            throw new LogicException('Batas pemindaian harus antara 1 dan 100.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pemindaian harus memulai transaksi sendiri.');
        }
        [$ids, $wrapped] = DB::transaction(function () use ($limit): array {
            $cursor = DB::table('rental_xendit_pairing_cursors')->where('id', 2)->lockForUpdate()->first();
            if (! $cursor) {
                throw new LogicException('Cursor pembukuan tidak ditemukan.');
            }
            $after = ((string) $cursor->last_event_id === '0') ? 0 : DraftDatabaseInteger::positive($cursor->last_event_id);
            $ids = DB::table('rental_xendit_receipts as receipt')->where('receipt.environment', 'test')
                ->where('receipt.state', 'review')->where('receipt.id', '>', $after)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('rental_xendit_bookings as booking')
                        ->whereColumn('booking.rental_xendit_receipt_id', 'receipt.id');
                })->orderBy('receipt.id')->limit($limit)->pluck('receipt.id')
                ->map(static fn ($id): int => DraftDatabaseInteger::positive($id))->all();
            $wrapped = $ids === [] && $after !== 0;
            if ($ids !== [] || $wrapped) {
                DB::table('rental_xendit_pairing_cursors')->where('id', 2)->update([
                    'last_event_id' => $ids === [] ? 0 : end($ids), 'updated_at' => now(),
                ]);
            }

            return [$ids, $wrapped];
        }, 1);

        $result = ['scanned' => count($ids), 'booked' => 0, 'duplicate' => 0, 'held' => 0, 'wrapped' => $wrapped];
        foreach ($ids as $id) {
            try {
                $booking = app(XenditReceiptBooking::class)->book($id);
                $result[$booking['duplicate'] ? 'duplicate' : 'booked']++;
            } catch (DomainException|ValidationException) {
                // Dana/bukti anomali tetap di review, tidak dianggap gagal dan
                // tidak boleh dibuang. Setelah cursor berputar akan diperiksa
                // ulang; operator tetap membutuhkan alarm dan prosedur nyata.
                $result['held']++;
            }
        }

        return $result;
    }
}
