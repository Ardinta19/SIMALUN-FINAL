<?php

namespace App\Services;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Support\DepositPolicy;
use App\Support\DraftDatabaseInteger;
use App\Support\XenditSessionClient;
use App\Support\XenditSessionPayload;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pengiriman satu kali untuk upaya yang sudah direservasi. BELUM terhubung ke
 * aplikasi, bukan otorisasi pelanggan dan bukan izin mengaktifkan gateway.
 * Caller harus menjamin reservasi, otorisasi, konfigurasi test, seluruh
 * protokol lock dan penanganan event/rekonsiliasi sebelum dipakai. Kegagalan
 * sesudah commit claim selalu ditahan; tidak ada retry POST secara otomatis.
 */
final class XenditSessionDispatch
{
    /** @return 'open'|'unknown'|'held' */
    public function dispatch(int $attemptId, string $businessId, string $secretKey): string
    {
        // Opt-in internal; tidak ada konfigurasi atau route yang mengaktifkan
        // dispatch ini. Nilai true saja TIDAK membuktikan kredensial test.
        if (config('xendit.internal_dispatch_enabled') !== true) {
            throw new LogicException('Pengiriman sesi Xendit belum diaktifkan.');
        }
        if ($attemptId < 1 || preg_match('/\A[A-Za-z0-9_-]{1,255}\z/D', $businessId) !== 1) {
            throw new DomainException('Data upaya pembayaran tidak valid.');
        }
        // Bangun client sebelum claim: konfigurasi rusak tidak boleh membuat
        // state submitting seolah-olah POST sudah dicoba.
        $client = new XenditSessionClient($secretKey, $businessId);
        $this->requireOwnTransaction();
        $unitId = DB::table('rental_xendit_attempts')->where('id', $attemptId)->value('rental_order_unit_id');
        if ($unitId === null) {
            throw new DomainException('Upaya pembayaran tidak ditemukan.');
        }
        $orderId = DB::table('rental_order_units')->where('id', $unitId)->value('rental_order_id');
        $ownerId = $orderId === null ? null : DB::table('rental_orders')->where('id', $orderId)->value('customer_id');
        if ($orderId === null || $ownerId === null) {
            throw new DomainException('Upaya pembayaran memerlukan pemeriksaan.');
        }

        $claim = DB::transaction(function () use ($attemptId, $businessId, $unitId, $orderId, $ownerId): ?array {
            $owner = User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            if (! $owner || $owner->role !== 'customer' || ! $owner->is_active || ! $order || ! $unit || ! $attempt
                || (string) $order->getRawOriginal('customer_id') !== (string) $owner->getKey()
                || (string) $unit->getRawOriginal('rental_order_id') !== (string) $order->getKey()
                || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()
                || $attempt->getRawOriginal('environment') !== 'test'
                || $attempt->getRawOriginal('business_id') !== $businessId
                || $attempt->getRawOriginal('currency') !== 'IDR') {
                throw new DomainException('Upaya pembayaran memerlukan pemeriksaan.');
            }
            if ($attempt->getRawOriginal('state') !== 'reserved') {
                return null;
            }
            if ($unit->status !== RentalOrderUnit::STATUS_CONFIRMED
                || in_array($unit->progress, ['handed_over', 'returned'], true)
                || $unit->payment_review_hold || app(RentalPaymentDeadline::class)->isDue($unit)
                || $attempt->getRawOriginal('provider_session_id') !== null
                || $attempt->getRawOriginal('checkout_url') !== null) {
                throw new DomainException('Upaya pembayaran memerlukan pemeriksaan.');
            }
            $reference = $attempt->getRawOriginal('reference_id');
            $amount = DraftDatabaseInteger::positive($attempt->getRawOriginal('amount'));
            if (! is_string($reference)) {
                throw new DomainException('Upaya pembayaran memerlukan pemeriksaan.');
            }
            XenditSessionPayload::make($reference, $amount);
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $attemptCount = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
                ->orderBy('id')->lockForUpdate()->get(['id'])->count();
            $payable = $unit->payableAmount();
            if ($attemptCount !== 1 || $payable === null || ($allocation['manual'] === 0 && ! DepositPolicy::acceptsFirstPayment($amount, $payable))) {
                throw new DomainException('Upaya pembayaran memerlukan pemeriksaan.');
            }
            $attempt->forceFill(['state' => 'submitting'])->save();

            return ['reference' => $reference, 'amount' => $amount];
        }, 1);
        if ($claim === null) {
            return 'held';
        }

        // Transaksi claim harus sudah commit; jangan panggil provider di bawah
        // lock. Crash di sini meninggalkan submitting, bukan izin mencoba ulang.
        $result = $client->create($claim['reference'], $claim['amount']);

        return DB::transaction(function () use ($attemptId, $businessId, $unitId, $orderId, $ownerId, $claim, $result): string {
            $owner = User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            if (! $unit || ! $attempt || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()
                || $attempt->getRawOriginal('state') !== 'submitting'
                || $attempt->getRawOriginal('environment') !== 'test'
                || $attempt->getRawOriginal('business_id') !== $businessId
                || $attempt->getRawOriginal('reference_id') !== $claim['reference']
                || DraftDatabaseInteger::positive($attempt->getRawOriginal('amount')) !== $claim['amount']
                || $attempt->getRawOriginal('currency') !== 'IDR'
                || $attempt->getRawOriginal('provider_session_id') !== null
                || $attempt->getRawOriginal('checkout_url') !== null) {
                throw new DomainException('Hasil upaya pembayaran memerlukan pemeriksaan.');
            }
            if ($result['outcome'] !== 'candidate') {
                $attempt->forceFill(['state' => 'unknown'])->save();

                return 'unknown';
            }
            // Perubahan unit saat HTTP berjalan tidak boleh memperlihatkan URL
            // sebagai siap dibayar. Sesi tetap dicatat dan ditahan untuk review.
            $eligible = $owner !== null && $owner->role === 'customer' && $owner->is_active && $order !== null
                && (string) $order->getRawOriginal('customer_id') === (string) $owner->getKey()
                && (string) $unit->getRawOriginal('rental_order_id') === (string) $order->getKey()
                && $unit->status === RentalOrderUnit::STATUS_CONFIRMED
                && ! in_array($unit->progress, ['handed_over', 'returned'], true)
                && ! $unit->payment_review_hold && ! app(RentalPaymentDeadline::class)->isDue($unit);
            if ($eligible) {
                try {
                    $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
                    $attemptCount = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
                        ->orderBy('id')->lockForUpdate()->get(['id'])->count();
                    $payable = $unit->payableAmount();
                    $eligible = $attemptCount === 1 && $payable !== null
                        && ($allocation['manual'] !== 0 || DepositPolicy::acceptsFirstPayment($claim['amount'], $payable));
                } catch (ValidationException) {
                    $eligible = false;
                }
            }
            $attempt->forceFill([
                'state' => $eligible ? 'open' : 'review',
                'provider_session_id' => $result['session_id'],
                'checkout_url' => $result['checkout_url'],
            ])->save();

            return $eligible ? 'open' : 'held';
        }, 1);
    }

    private function requireOwnTransaction(): void
    {
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pengiriman sesi harus memulai transaksi sendiri.');
        }
    }
}
