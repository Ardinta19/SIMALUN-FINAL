<?php

namespace App\Services;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalPaymentRefund;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Support\DraftDatabaseInteger;
use App\Support\ManualAllocationDraft;
use App\Support\XenditReservationCapacity;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Reservasi test sebelum dispatch; controller pelanggan tetap tertutup secara default.
 * Sakelar internal sengaja tidak tersedia untuk deployment. Perlu pembuktian
 * protokol SEMUA penulis, otorisasi, recovery dan konkurensi sebelum aktivasi.
 */
final class XenditSessionReservation
{
    public function reserve(int $unitId, int $customerId, int $amount, string $businessId): RentalXenditAttempt
    {
        if (config('xendit.internal_reservation_enabled') !== true) {
            throw new LogicException('Reservasi Xendit belum diaktifkan.');
        }
        if ($unitId < 1 || $customerId < 1 || preg_match('/\A[A-Za-z0-9_-]{1,255}\z/D', $businessId) !== 1) {
            throw new DomainException('Reservasi pembayaran tidak valid.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Reservasi harus memulai transaksi sendiri.');
        }

        $orderId = DB::table('rental_order_units')->where('id', $unitId)->value('rental_order_id');
        if ($orderId === null) {
            throw new DomainException('Unit pembayaran tidak tersedia.');
        }

        return DB::transaction(function () use ($unitId, $customerId, $amount, $businessId, $orderId): RentalXenditAttempt {
            // Kunci user, pesanan lalu unit: rating pesanan juga mengunci
            // pesanan sebelum unit. Revalidasi lookup yang terjadi di luar
            // transaksi; seluruh urutan global tetap harus diuji MariaDB.
            $customer = User::query()->whereKey($customerId)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            if (! $customer || $customer->role !== 'customer' || ! $customer->is_active || ! $order || ! $unit
                || (string) $unit->getRawOriginal('rental_order_id') !== (string) $order->getKey()) {
                throw new DomainException('Unit pembayaran tidak tersedia.');
            }
            if ((string) $order->getRawOriginal('customer_id') !== (string) $customer->id || $unit->status !== RentalOrderUnit::STATUS_CONFIRMED
                || in_array($unit->progress, ['handed_over', 'returned'], true) || $unit->payment_review_hold
                || app(RentalPaymentDeadline::class)->isDue($unit)) {
                throw new DomainException('Unit pembayaran tidak tersedia.');
            }
            $attemptCount = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
                ->orderBy('id')->lockForUpdate()->get(['id'])->count();
            $payments = $unit->payments()->reorder()->orderBy('id')->lockForUpdate()->get(['id', 'amount', 'status'])
                ->map(static fn (RentalPayment $payment): array => [
                    'id' => DraftDatabaseInteger::positive($payment->getRawOriginal('id')),
                    'amount' => DraftDatabaseInteger::positive($payment->getRawOriginal('amount')),
                    'status' => $payment->getRawOriginal('status'),
                ])->all();
            $refunds = $unit->refunds()->reorder()->orderBy('rental_payment_refunds.id')->lockForUpdate()
                ->get(['rental_payment_refunds.id', 'rental_payment_refunds.rental_payment_id', 'rental_payment_refunds.amount'])
                ->map(static fn (RentalPaymentRefund $refund): array => [
                    'id' => DraftDatabaseInteger::positive($refund->getRawOriginal('id')),
                    'payment_id' => DraftDatabaseInteger::positive($refund->getRawOriginal('rental_payment_id')),
                    'amount' => DraftDatabaseInteger::positive($refund->getRawOriginal('amount')),
                ])->all();
            $manual = ManualAllocationDraft::net($payments, $refunds);
            XenditReservationCapacity::remainingAfterReservation($amount, $unit->payableAmount(), $manual, $attemptCount);

            $attempt = new RentalXenditAttempt;
            $attempt->forceFill([
                'rental_order_unit_id' => $unit->id, 'reference_id' => 'test-'.(string) Str::uuid(),
                'business_id' => $businessId, 'environment' => 'test', 'amount' => $amount,
                'currency' => 'IDR', 'state' => 'reserved',
            ])->save();

            return $attempt;
        }, 1);
    }
}
