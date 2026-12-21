<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditReceipt;
use App\Models\RentalXenditReceiptCapture;
use App\Models\RentalXenditWebhookEvent;
use App\Support\DraftDatabaseInteger;
use App\Support\XenditEvidenceMatcher;
use DomainException;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

/**
 * Mencatat KANDIDAT untuk review dari dua event inbox yang sudah diterima.
 * Belum ada route/worker, validasi provider online, alokasi, kas, atau dana
 * otomatis. Jangan menganggap baris review sebagai pembayaran terverifikasi.
 */
final class XenditReceiptReview
{
    /** @return array{id: int, duplicate: bool} */
    public function match(int $attemptId, int $sessionEventId, int $paymentEventId): array
    {
        if ($attemptId < 1 || $sessionEventId < 1 || $paymentEventId < 1 || $sessionEventId === $paymentEventId) {
            throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pemeriksaan bukti harus memulai transaksi baru.');
        }

        // Cari kandidat unit di luar transaksi, lalu kunci unit terlebih dahulu
        // dan verifikasi ulang hubungan itu di bawah lock sebelum dipakai.
        $unitId = DB::table('rental_xendit_attempts')->where('id', $attemptId)->value('rental_order_unit_id');
        if ($unitId === null) {
            throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
        }

        return DB::transaction(function () use ($attemptId, $sessionEventId, $paymentEventId, $unitId): array {
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            if (! $unit || ! $attempt || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            $events = RentalXenditWebhookEvent::query()->whereIn('id', [$sessionEventId, $paymentEventId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sessionEvent = $events->get($sessionEventId);
            $paymentEvent = $events->get($paymentEventId);
            $business = $attempt->getRawOriginal('business_id');
            foreach ([$sessionEvent, $paymentEvent] as $event) {
                if (! $event || $event->environment !== 'test' || $event->business_id !== $business
                    || ! in_array($event->state, ['received', 'review'], true)) {
                    throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
                }
            }
            if ($sessionEvent->event_name !== 'payment_session.completed' || $paymentEvent->event_name !== 'payment.capture') {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            try {
                $session = json_decode($sessionEvent->payload, true, 64, JSON_THROW_ON_ERROR);
                $payment = json_decode($paymentEvent->payload, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            if (! is_array($session) || ! is_array($payment)) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            $evidence = XenditEvidenceMatcher::match([
                'business_id' => $business,
                'reference_id' => $attempt->getRawOriginal('reference_id'),
                'session_id' => $attempt->getRawOriginal('provider_session_id'),
                'environment' => $attempt->getRawOriginal('environment'),
                'currency' => $attempt->getRawOriginal('currency'),
                'amount' => DraftDatabaseInteger::positive($attempt->getRawOriginal('amount')),
            ], $session, $payment);

            $existing = RentalXenditReceipt::query()->where('environment', 'test')
                ->where('business_id', $business)->where('provider_payment_id', $evidence['payment_id'])
                ->lockForUpdate()->first();
            if ($existing) {
                $captures = $existing->captures()->orderBy('id')->lockForUpdate()->get(['provider_capture_id'])
                    ->map(fn (RentalXenditReceiptCapture $capture) => $capture->getRawOriginal('provider_capture_id'))->all();
                sort($captures, SORT_STRING);
                if ((string) $existing->rental_xendit_attempt_id !== (string) $attempt->getKey()
                    || $existing->provider_request_id !== $evidence['payment_request_id']
                    || DraftDatabaseInteger::positive($existing->getRawOriginal('amount')) !== $evidence['amount']
                    || $existing->currency !== 'IDR' || $captures !== $evidence['capture_ids']) {
                    throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
                }
                $this->markForReview($sessionEvent, $paymentEvent);

                return ['id' => (int) $existing->id, 'duplicate' => true];
            }

            $receipt = new RentalXenditReceipt;
            $receipt->forceFill([
                'rental_xendit_attempt_id' => $attempt->id,
                'session_event_id' => $sessionEvent->id,
                'payment_event_id' => $paymentEvent->id,
                'environment' => 'test', 'business_id' => $business,
                'provider_payment_id' => $evidence['payment_id'],
                'provider_request_id' => $evidence['payment_request_id'],
                'amount' => $evidence['amount'], 'currency' => 'IDR', 'state' => 'review',
            ])->save();
            foreach ($evidence['capture_ids'] as $captureId) {
                $capture = new RentalXenditReceiptCapture;
                $capture->forceFill([
                    'rental_xendit_receipt_id' => $receipt->id,
                    'environment' => 'test', 'business_id' => $business,
                    'provider_capture_id' => $captureId,
                ])->save();
            }
            $this->markForReview($sessionEvent, $paymentEvent);

            return ['id' => (int) $receipt->id, 'duplicate' => false];
        }, 1);
    }

    private function markForReview(RentalXenditWebhookEvent $session, RentalXenditWebhookEvent $payment): void
    {
        foreach ([$session, $payment] as $event) {
            if ($event->state === 'received') {
                $event->forceFill(['state' => 'review'])->save();
            }
        }
    }
}
