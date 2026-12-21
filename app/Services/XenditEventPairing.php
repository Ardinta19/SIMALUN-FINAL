<?php

namespace App\Services;

use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditWebhookEvent;
use DomainException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Penemuan pasangan kandidat inbox untuk review; scheduler-nya tertutup secara
 * default dan tidak mengonfirmasi pembayaran/uang. Indeks hanyalah petunjuk;
 * XenditReceiptReview membaca ulang payload terenkripsi dan memeriksa bukti.
 */
final class XenditEventPairing
{
    /** @return 'matched'|'waiting'|'held' */
    public function pair(int $eventId): string
    {
        if ($eventId < 1) {
            throw new DomainException('Event pembayaran tidak valid.');
        }
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pencocokan event harus memulai transaksi sendiri.');
        }
        $seed = RentalXenditWebhookEvent::query()->find($eventId);
        if (! $seed || $seed->environment !== 'test' || ! in_array($seed->state, ['received', 'review'], true)
            || ! in_array($seed->event_name, ['payment_session.completed', 'payment.capture'], true)
            || ! is_string($seed->business_id) || ! is_string($seed->provider_payment_id)) {
            return 'held';
        }
        // Jangan mengabaikan delivery lain di sisi seed: jika dua body berbeda
        // menunjuk payment yang sama, salah satunya bisa bertentangan meskipun
        // sisi lain hanya punya satu event. Retry identik sudah dideduplikasi
        // oleh inbox; delivery berbeda ditahan untuk pemeriksaan.
        $sameSide = RentalXenditWebhookEvent::query()
            ->where('environment', 'test')->where('business_id', $seed->business_id)
            ->where('provider_payment_id', $seed->provider_payment_id)->where('event_name', $seed->event_name)
            ->whereIn('state', ['received', 'review'])->orderBy('id')->limit(2)->get(['id']);
        if ($sameSide->count() !== 1 || (string) $sameSide->first()->id !== (string) $seed->id) {
            return 'held';
        }
        $opposite = $seed->event_name === 'payment.capture' ? 'payment_session.completed' : 'payment.capture';
        $candidates = RentalXenditWebhookEvent::query()
            ->where('environment', 'test')->where('business_id', $seed->business_id)
            ->where('provider_payment_id', $seed->provider_payment_id)->where('event_name', $opposite)
            ->whereIn('state', ['received', 'review'])->orderBy('id')->limit(2)->get();
        if ($candidates->isEmpty()) {
            return 'waiting';
        }
        // Jangan memilih satu dari beberapa delivery berbeda secara diam-diam:
        // mereka mungkin berisi bukti yang bertentangan. Semua tetap disimpan.
        if ($candidates->count() !== 1) {
            return 'held';
        }
        $session = $seed->event_name === 'payment_session.completed' ? $seed : $candidates->first();
        $payment = $seed->event_name === 'payment.capture' ? $seed : $candidates->first();
        if (! is_string($session->session_reference_id)) {
            return 'held';
        }
        $attempt = RentalXenditAttempt::query()->where('environment', 'test')
            ->where('business_id', $seed->business_id)->where('reference_id', $session->session_reference_id)->first();
        if (! $attempt || $attempt->provider_session_id === null) {
            return 'waiting';
        }
        try {
            app(XenditReceiptReview::class)->match((int) $attempt->id, (int) $session->id, (int) $payment->id);
        } catch (DomainException) {
            // Bentuk/nominal/identitas berbeda, atau histori bertentangan. Event
            // tidak dihapus atau diubah menjadi sukses; perlu investigasi.
            return 'held';
        }

        return 'matched';
    }
}
