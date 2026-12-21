<?php

namespace App\Services;

use App\Models\FinanceEntry;
use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditBooking;
use App\Models\RentalXenditReceipt;
use App\Models\RentalXenditReceiptCapture;
use App\Models\RentalXenditWebhookEvent;
use App\Support\DepositPolicy;
use App\Support\DraftDatabaseInteger;
use App\Support\XenditEvidenceMatcher;
use DomainException;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

/**
 * Pembukuan kandidat TEST oleh worker internal yang tertutup secara default.
 * Catatan test masuk ke tabel pembayaran dan kas biasa: jangan pernah gunakan
 * database operasional. Ini BUKAN izin menerima dana nyata. Pembuktian provider,
 * konkurensi MariaDB, rekonsiliasi dan audit seluruh penulis masih wajib.
 */
final class XenditReceiptBooking
{
    /** @return array{payment_id: int, duplicate: bool} */
    public function book(int $receiptId): array
    {
        if (config('xendit.internal_booking_enabled') !== true) {
            throw new LogicException('Pembukuan Xendit belum diaktifkan.');
        }
        if ($receiptId < 1) {
            throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pembukuan harus memulai transaksi sendiri.');
        }
        // Lookup tanpa lock hanya untuk menentukan urutan lock; semua identitas
        // diperiksa ulang setelah unit, upaya, event dan receipt dikunci.
        $candidate = DB::table('rental_xendit_receipts')->where('id', $receiptId)
            ->first(['rental_xendit_attempt_id', 'session_event_id', 'payment_event_id']);
        $unitId = $candidate === null ? null : DB::table('rental_xendit_attempts')
            ->where('id', $candidate->rental_xendit_attempt_id)->value('rental_order_unit_id');
        if (! $candidate || $unitId === null) {
            throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
        }

        return DB::transaction(function () use ($candidate, $receiptId, $unitId): array {
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($candidate->rental_xendit_attempt_id)->lockForUpdate()->first();
            $events = RentalXenditWebhookEvent::query()->whereIn('id', [$candidate->session_event_id, $candidate->payment_event_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $receipt = RentalXenditReceipt::query()->whereKey($receiptId)->lockForUpdate()->first();
            if (! $unit || ! $attempt || ! $receipt
                || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()
                || (string) $receipt->getRawOriginal('rental_xendit_attempt_id') !== (string) $attempt->getKey()
                || (string) $receipt->getRawOriginal('session_event_id') !== (string) $candidate->session_event_id
                || (string) $receipt->getRawOriginal('payment_event_id') !== (string) $candidate->payment_event_id
                || (string) $candidate->session_event_id === (string) $candidate->payment_event_id
                || $receipt->state !== 'review' || $receipt->environment !== 'test'
                || $attempt->environment !== 'test' || $attempt->state !== 'open'
                || $receipt->business_id !== $attempt->business_id || $receipt->currency !== 'IDR') {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            $session = $events->get($candidate->session_event_id);
            $paymentEvent = $events->get($candidate->payment_event_id);
            foreach ([$session, $paymentEvent] as $event) {
                if (! $event || $event->environment !== 'test' || $event->business_id !== $attempt->business_id
                    || ! in_array($event->state, ['received', 'review'], true)
                    || ! is_string($event->body_sha256) || ! is_string($event->payload)
                    || ! hash_equals($event->body_sha256, hash('sha256', $event->payload))) {
                    throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
                }
            }
            if ($session->event_name !== 'payment_session.completed' || $paymentEvent->event_name !== 'payment.capture') {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            try {
                $sessionBody = json_decode($session->payload, true, 64, JSON_THROW_ON_ERROR);
                $paymentBody = json_decode($paymentEvent->payload, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            if (! is_array($sessionBody) || ! is_array($paymentBody)) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }
            $evidence = XenditEvidenceMatcher::match([
                'business_id' => $attempt->business_id, 'reference_id' => $attempt->reference_id,
                'session_id' => $attempt->provider_session_id, 'environment' => $attempt->environment,
                'currency' => $attempt->currency, 'amount' => DraftDatabaseInteger::positive($attempt->getRawOriginal('amount')),
            ], $sessionBody, $paymentBody);
            $captures = $receipt->captures()->orderBy('id')->lockForUpdate()->get()
                ->map(static function (RentalXenditReceiptCapture $capture) use ($attempt): string {
                    if ($capture->environment !== 'test' || $capture->business_id !== $attempt->business_id) {
                        throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
                    }

                    return $capture->provider_capture_id;
                })->all();
            sort($captures, SORT_STRING);
            if ($receipt->provider_payment_id !== $evidence['payment_id']
                || $receipt->provider_request_id !== $evidence['payment_request_id']
                || DraftDatabaseInteger::positive($receipt->getRawOriginal('amount')) !== $evidence['amount']
                || $captures !== $evidence['capture_ids']) {
                throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
            }

            $existing = RentalXenditBooking::query()->where('rental_xendit_attempt_id', $attempt->id)->lockForUpdate()->first();
            if ($existing) {
                $payment = RentalPayment::query()->whereKey($existing->rental_payment_id)->lockForUpdate()->first();
                $entry = $payment && $payment->finance_entry_id
                    ? FinanceEntry::query()->whereKey($payment->finance_entry_id)->lockForUpdate()->first() : null;
                if ((string) $existing->rental_xendit_receipt_id !== (string) $receipt->id || ! $payment || ! $entry
                    || (string) $payment->rental_order_unit_id !== (string) $unit->id || $payment->status !== 'verified'
                    || DraftDatabaseInteger::positive($payment->getRawOriginal('amount')) !== $evidence['amount']
                    || $entry->source_type !== 'rental_payment' || (string) $entry->source_id !== (string) $payment->id
                    || $entry->entry_type !== 'income' || DraftDatabaseInteger::positive($entry->getRawOriginal('amount')) !== $evidence['amount']) {
                    throw new DomainException('Pembukuan pembayaran memerlukan pemeriksaan.');
                }

                return ['payment_id' => (int) $payment->id, 'duplicate' => true];
            }

            // Hindari alokasi otomatis terhadap unit terlambat, batal, hold,
            // sudah diserahkan, atau bila terdapat lebih dari satu upaya.
            if ($unit->status !== RentalOrderUnit::STATUS_CONFIRMED || $unit->payment_review_hold
                || in_array($unit->progress, ['handed_over', 'returned'], true)
                || app(RentalPaymentDeadline::class)->isDue($unit)
                || RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== 1) {
                throw new DomainException('Pembayaran harus ditinjau sebelum dialokasikan.');
            }
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $payable = $unit->payableAmount();
            if ($payable === null || ($allocation['manual'] === 0 && ! DepositPolicy::acceptsFirstPayment($evidence['amount'], $payable))) {
                throw new DomainException('Pembayaran harus ditinjau sebelum dialokasikan.');
            }
            $payment = $unit->payments()->create([
                'amount' => $evidence['amount'], 'proof_path' => 'xendit-system/receipt-'.$receipt->id,
                'status' => 'verified', 'submitted_at' => now(), 'verified_at' => now(),
                'verified_by' => null, 'admin_note' => 'Pembayaran Xendit test.',
            ]);
            $time = now('Asia/Jakarta');
            $entry = FinanceEntry::create([
                'entry_date' => $time->toDateString(), 'period_key' => $time->format('Y-m'),
                'entry_type' => 'income', 'category' => 'income', 'amount' => $evidence['amount'],
                'source_type' => 'rental_payment', 'source_id' => $payment->id,
                'notes' => 'Pembayaran Xendit test unit sewa #'.$unit->id, 'created_by' => null,
            ]);
            $payment->update(['finance_entry_id' => $entry->id]);
            $booking = new RentalXenditBooking;
            $booking->forceFill([
                'rental_xendit_attempt_id' => $attempt->id,
                'rental_xendit_receipt_id' => $receipt->id,
                'rental_payment_id' => $payment->id,
            ])->save();
            app(RentalNotifications::class)->customerForUnit($unit, 'Pembayaran Xendit test tercatat', 'Pembayaran test untuk unit '.$unit->product_name.' telah dicatat.');
            app(RentalNotifications::class)->adminsForUnit($unit, 'Pembayaran Xendit test tercatat', 'Pembayaran test untuk unit '.$unit->product_name.' telah dicatat.');

            return ['payment_id' => (int) $payment->id, 'duplicate' => false];
        }, 1);
    }
}
