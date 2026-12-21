<?php

namespace App\Services;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditReceipt;
use App\Models\RentalXenditWebhookEvent;
use App\Models\User;
use App\Support\DepositPolicy;
use App\Support\DraftDatabaseInteger;
use App\Support\XenditEvidenceMatcher;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use LogicException;

/**
 * Rekonsiliasi upaya Xendit test yang POST-nya ambigu atau sesinya berakhir.
 *
 * Kasus ambigu: POST create-session sudah diproses provider tetapi respons
 * 201-nya hilang (timeout/crash), sehingga upaya lokal tertahan di state
 * `submitting`/`unknown` tanpa ID sesi dan tanpa checkout URL. POST tidak
 * boleh diulang. Webhook yang sudah terautentikasi token dan tersimpan di
 * inbox adalah satu-satunya jalan pulang: bila event
 * `payment_session.completed` (dengan atau tanpa `payment.capture`) cocok
 * ketat dengan upaya lokal, ID sesi dari event diadopsi dan upaya lanjut ke
 * review/pembukuan seperti biasa. Adopsi tidak pernah mencatat pembayaran
 * atau kas; bukti uang tetap memerlukan pasangan event penuh dan pembukuan.
 *
 * Kunci baris mengikuti urutan global yang sama dengan dispatch:
 * user -> order -> unit -> attempt -> event.
 */
final class XenditAttemptRecovery
{
    /**
     * Adopsi ID sesi dari event completed yang terautentikasi untuk upaya
     * ambigu. Mengembalikan true bila ID sesi kini tercatat (baru diadopsi
     * atau memang sudah sama dengan nilai di event).
     */
    public function adoptCompleted(int $attemptId, int $sessionEventId, ?int $paymentEventId): bool
    {
        if ($attemptId < 1 || $sessionEventId < 1 || $paymentEventId === $sessionEventId) {
            return false;
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Recovery upaya harus memulai transaksi sendiri.');
        }
        $unitId = DB::table('rental_xendit_attempts')->where('id', $attemptId)->value('rental_order_unit_id');
        if ($unitId === null) {
            return false;
        }
        $orderId = DB::table('rental_order_units')->where('id', $unitId)->value('rental_order_id');
        $ownerId = $orderId === null ? null : DB::table('rental_orders')->where('id', $orderId)->value('customer_id');
        if ($orderId === null || $ownerId === null) {
            return false;
        }
        $eventIds = $paymentEventId === null ? [$sessionEventId] : [$sessionEventId, $paymentEventId];

        return DB::transaction(function () use ($attemptId, $paymentEventId, $unitId, $orderId, $ownerId, $eventIds): bool {
            $owner = User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            if (! $owner || ! $order || ! $unit || ! $attempt
                || (string) $order->getRawOriginal('customer_id') !== (string) $owner->getKey()
                || (string) $unit->getRawOriginal('rental_order_id') !== (string) $order->getKey()
                || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()
                || $attempt->getRawOriginal('environment') !== 'test'
                || $attempt->getRawOriginal('currency') !== 'IDR'
                || $attempt->getRawOriginal('provider_session_id') !== null
                || $attempt->getRawOriginal('checkout_url') !== null
                || ! in_array($attempt->getRawOriginal('state'), ['submitting', 'unknown'], true)) {
                return false;
            }
            $business = $attempt->getRawOriginal('business_id');
            $reference = $attempt->getRawOriginal('reference_id');
            if (! is_string($business) || ! is_string($reference)) {
                return false;
            }
            try {
                $amount = DraftDatabaseInteger::positive($attempt->getRawOriginal('amount'));
            } catch (DomainException) {
                return false;
            }
            $events = RentalXenditWebhookEvent::query()->whereIn('id', $eventIds)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sessionEvent = $events->get($eventIds[0]);
            $paymentEvent = $paymentEventId === null ? null : $events->get($paymentEventId);
            if (! $sessionEvent || $sessionEvent->environment !== 'test'
                || $sessionEvent->business_id !== $business
                || $sessionEvent->event_name !== 'payment_session.completed'
                || ! in_array($sessionEvent->state, ['received', 'review'], true)
                || ($paymentEventId !== null && (! $paymentEvent || $paymentEvent->environment !== 'test'
                    || $paymentEvent->business_id !== $business
                    || $paymentEvent->event_name !== 'payment.capture'
                    || ! in_array($paymentEvent->state, ['received', 'review'], true)))) {
                return false;
            }
            $session = $this->decode($sessionEvent->payload);
            $payment = $paymentEvent === null ? null : $this->decode($paymentEvent->payload);
            if ($session === null || ($paymentEventId !== null && $payment === null)) {
                return false;
            }
            $candidate = $this->identifier($session['data']['payment_session_id'] ?? null, 128);
            if ($candidate === null) {
                return false;
            }
            // ID sesi yang sama tidak boleh dimiliki upaya lain (juga ditegakkan
            // unique index; pemeriksaan ini membuat penolakan tetap tenang).
            $ownerOther = RentalXenditAttempt::query()->where('environment', 'test')
                ->where('business_id', $business)->where('provider_session_id', $candidate)
                ->whereKeyNot($attempt->getKey())->lockForUpdate()->first();
            if ($ownerOther !== null) {
                return false;
            }
            $context = [
                'business_id' => $business,
                'reference_id' => $reference,
                'session_id' => $candidate,
                'environment' => 'test',
                'currency' => 'IDR',
                'amount' => $amount,
            ];
            if ($payment !== null) {
                // Bukti penuh: matcher yang sama dengan review/pembukuan.
                try {
                    XenditEvidenceMatcher::match($context, $session, $payment);
                } catch (DomainException) {
                    return false;
                }
            } elseif (! $this->validCompletedSession($session, $business, $reference, $amount, $candidate)) {
                return false;
            }
            $eligible = $this->eligibleOpen($owner, $order, $unit, $attempt, $amount);
            // Checkout URL sengaja tetap kosong: sesi completed berarti tidak
            // perlu dibuka lagi, dan URL dari webhook tidak dipercaya.
            $attempt->forceFill([
                'provider_session_id' => $candidate,
                'state' => $eligible ? 'open' : 'review',
            ])->save();
            if (! $eligible) {
                app(RentalNotifications::class)->adminsForUnit($unit, 'Pembayaran Xendit test memerlukan pemeriksaan', 'Sesi pembayaran uji unit '.$unit->product_name.' pulih dari event provider, tetapi unit tidak lagi memenuhi syarat pembukuan otomatis. Periksa sebelum dana dipakai.');
            }

            return true;
        }, 1);
    }

    /**
     * Tangani satu event `payment_session.expired` terautentikasi: upaya yang
     * bersangkutan ditandai `review` (tetap menahan kapasitas) dan admin serta
     * pelanggan diberi tahu. Tidak melepaskan kapasitas dan tidak membuat
     * upaya baru — sesi kedaluwarsa tidak membuktikan tidak ada pembayaran
     * yang sedang dalam perjalanan, jadi pelepasan tetap keputusan operator
     * setelah pemeriksaan terpisah.
     *
     * @return 'matched'|'waiting'|'held'
     */
    public function handleExpired(int $eventId): string
    {
        if ($eventId < 1) {
            return 'held';
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Recovery kedaluwarsa harus memulai transaksi sendiri.');
        }
        $seed = RentalXenditWebhookEvent::query()->find($eventId);
        if (! $seed || $seed->environment !== 'test'
            || $seed->event_name !== 'payment_session.expired'
            || ! in_array($seed->state, ['received', 'review'], true)
            || ! is_string($seed->session_reference_id) || ! is_string($seed->business_id)) {
            return 'held';
        }
        $candidates = RentalXenditAttempt::query()->where('environment', 'test')
            ->where('business_id', $seed->business_id)
            ->where('reference_id', $seed->session_reference_id)
            ->orderBy('id')->limit(2)->get(['id', 'rental_order_unit_id']);
        if ($candidates->isEmpty()) {
            return 'waiting';
        }
        if ($candidates->count() !== 1) {
            return 'held';
        }
        $attemptId = (int) $candidates->first()->getKey();
        $unitId = $candidates->first()->getRawOriginal('rental_order_unit_id');
        $orderId = DB::table('rental_order_units')->where('id', $unitId)->value('rental_order_id');
        $ownerId = $orderId === null ? null : DB::table('rental_orders')->where('id', $orderId)->value('customer_id');
        if ($orderId === null || $ownerId === null) {
            return 'held';
        }

        return DB::transaction(function () use ($attemptId, $eventId, $unitId, $orderId, $ownerId): string {
            $owner = User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $attempt = RentalXenditAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            $event = RentalXenditWebhookEvent::query()->whereKey($eventId)->lockForUpdate()->first();
            if (! $owner || ! $order || ! $unit || ! $attempt || ! $event
                || (string) $order->getRawOriginal('customer_id') !== (string) $owner->getKey()
                || (string) $unit->getRawOriginal('rental_order_id') !== (string) $order->getKey()
                || (string) $attempt->getRawOriginal('rental_order_unit_id') !== (string) $unit->getKey()
                || $attempt->getRawOriginal('environment') !== 'test'
                || $attempt->getRawOriginal('currency') !== 'IDR'
                || $event->environment !== 'test'
                || $event->event_name !== 'payment_session.expired'
                || ! in_array($event->state, ['received', 'review'], true)) {
                return 'held';
            }
            $business = $attempt->getRawOriginal('business_id');
            $reference = $attempt->getRawOriginal('reference_id');
            if (! is_string($business) || ! is_string($reference)
                || $event->business_id !== $business
                || $event->session_reference_id !== $reference) {
                return 'held';
            }
            try {
                $amount = DraftDatabaseInteger::positive($attempt->getRawOriginal('amount'));
            } catch (DomainException) {
                return 'held';
            }
            $body = $this->decode($event->payload);
            $candidate = $body === null ? null : $this->identifier($body['data']['payment_session_id'] ?? null, 128);
            if ($body === null || $candidate === null
                || ! $this->validExpiredSession($body, $business, $reference, $amount, $candidate)) {
                return 'held';
            }
            if ($attempt->getRawOriginal('provider_session_id') !== null
                && (string) $attempt->getRawOriginal('provider_session_id') !== $candidate) {
                return 'held';
            }
            // Bukti pembayaran yang sudah ada bertentangan dengan kedaluwarsa:
            // jangan timpa keputusan review/pembukuan yang sedang berjalan.
            $receipt = RentalXenditReceipt::query()
                ->where('rental_xendit_attempt_id', $attempt->getKey())
                ->orderBy('id')->lockForUpdate()->first();
            if ($receipt !== null) {
                return 'held';
            }
            if ($attempt->getRawOriginal('state') === 'review'
                && (string) $attempt->getRawOriginal('provider_session_id') === $candidate) {
                if ($event->state === 'received') {
                    $event->forceFill(['state' => 'review'])->save();
                }

                return 'matched';
            }
            if (! in_array($attempt->getRawOriginal('state'), ['reserved', 'submitting', 'unknown', 'open'], true)) {
                return 'held';
            }
            $attempt->forceFill(['provider_session_id' => $candidate, 'state' => 'review'])->save();
            $event->forceFill(['state' => 'review'])->save();
            app(RentalNotifications::class)->adminsForUnit($unit, 'Sesi pembayaran Xendit test berakhir', 'Sesi pembayaran uji unit '.$unit->product_name.' berakhir tanpa bukti pembayaran yang tercatat; upaya ditahan untuk pemeriksaan. Periksa antrean Xendit sebelum mengambil tindakan.');
            app(RentalNotifications::class)->customerForUnit($unit, 'Sesi pembayaran uji berakhir', 'Tautan pembayaran uji untuk unit '.$unit->product_name.' telah berakhir. Hubungi admin untuk melanjutkan pembayaran; jangan kirim pembayaran baru sebelum diarahkan admin.');

            return 'matched';
        }, 1);
    }

    /** Kelayakan membuka kembali upaya sebagai `open` (samakan dengan dispatch). */
    private function eligibleOpen(User $owner, RentalOrder $order, RentalOrderUnit $unit, RentalXenditAttempt $attempt, int $amount): bool
    {
        if ($owner->role !== 'customer' || ! $owner->is_active
            || $unit->status !== RentalOrderUnit::STATUS_CONFIRMED
            || in_array($unit->progress, ['handed_over', 'returned'], true)
            || $unit->payment_review_hold
            || app(RentalPaymentDeadline::class)->isDue($unit)) {
            return false;
        }
        try {
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $attemptCount = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
                ->orderBy('id')->lockForUpdate()->get(['id'])->count();
            $payable = $unit->payableAmount();

            return $attemptCount === 1 && $payable !== null
                && ($allocation['manual'] !== 0 || DepositPolicy::acceptsFirstPayment($amount, $payable));
        } catch (ValidationException) {
            return false;
        }
    }

    /** Validasi ketat event completed tunggal (tanpa payment.capture). */
    private function validCompletedSession(array $session, string $business, string $reference, int $amount, string $candidate): bool
    {
        $data = $session['data'] ?? null;

        return is_array($data)
            && ($session['event'] ?? null) === 'payment_session.completed'
            && ($session['business_id'] ?? null) === $business
            && ($data['business_id'] ?? null) === $business
            && ($data['reference_id'] ?? null) === $reference
            && ($data['payment_session_id'] ?? null) === $candidate
            && ($data['session_type'] ?? null) === 'PAY'
            && ($data['mode'] ?? null) === 'PAYMENT_LINK'
            && ($data['status'] ?? null) === 'COMPLETED'
            && ($data['currency'] ?? null) === 'IDR'
            && ($data['country'] ?? null) === 'ID'
            && $this->amountMatches($data['amount'] ?? null, $amount)
            && $this->identifier($data['payment_id'] ?? null, 128) !== null
            && $this->identifier($data['payment_request_id'] ?? null, 128) !== null;
    }

    /** Validasi ketat event expired tunggal. */
    private function validExpiredSession(array $session, string $business, string $reference, int $amount, string $candidate): bool
    {
        $data = $session['data'] ?? null;

        return is_array($data)
            && ($session['event'] ?? null) === 'payment_session.expired'
            && ($session['business_id'] ?? null) === $business
            && ($data['business_id'] ?? null) === $business
            && ($data['reference_id'] ?? null) === $reference
            && ($data['payment_session_id'] ?? null) === $candidate
            && ($data['session_type'] ?? null) === 'PAY'
            && ($data['mode'] ?? null) === 'PAYMENT_LINK'
            && ($data['status'] ?? null) === 'EXPIRED'
            && ($data['currency'] ?? null) === 'IDR'
            && ($data['country'] ?? null) === 'ID'
            && $this->amountMatches($data['amount'] ?? null, $amount);
    }

    private function amountMatches(mixed $value, int $amount): bool
    {
        return is_int($value) ? $value === $amount
            : is_float($value) && is_finite($value) && $value === (float) $amount;
    }

    private function identifier(mixed $value, int $max): ?string
    {
        return is_string($value) && strlen($value) <= $max
            && preg_match('/\A[A-Za-z0-9_-]+\z/D', $value) === 1 ? $value : null;
    }

    /** @return array<string, mixed>|null */
    private function decode(mixed $payload): ?array
    {
        if (! is_string($payload)) {
            return null;
        }
        try {
            $decoded = json_decode($payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
