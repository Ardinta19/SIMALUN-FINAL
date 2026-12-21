<?php

namespace App\Services;

use App\Models\RentalXenditWebhookEvent;
use App\Support\XenditWebhookToken;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

/**
 * Fondasi inbox webhook test; route HTTP tertutup secara default. Inbox tidak
 * mengonfirmasi pembayaran atau mengalokasikan dana. Caller hanya boleh
 * mengirim 2xx setelah commit; jangan membuka endpoint sebelum worker/review,
 * alert dan rekonsiliasi dapat menangani seluruh event yang ditahan.
 */
final class XenditWebhookInbox
{
    public const MAX_BODY_BYTES = 65536;

    /**
     * Simpan body persis sebagaimana diterima, terenkripsi. Header/token tidak
     * disimpan. Kesamaan body mendeteksi retry identik saja; perubahan timestamp
     * atau urutan JSON dapat menghasilkan baris berbeda untuk event yang sama.
     * Ini BUKAN idempotensi pembayaran/capture.
     *
     * @param array<mixed> $headerValues
     * @return array{id: int, duplicate: bool}
     */
    public function receive(string $body, string $expectedBusiness, ?string $token, array $headerValues): array
    {
        if (! XenditWebhookToken::matches($token, $headerValues)) {
            throw new DomainException('Event pembayaran tidak dapat diterima.');
        }
        if (strlen($body) > self::MAX_BODY_BYTES
            || preg_match('/\A[A-Za-z0-9_-]{1,255}\z/D', $expectedBusiness) !== 1) {
            throw new DomainException('Event pembayaran tidak dapat diterima.');
        }
        try {
            $decoded = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = null;
        }
        // Pesan yang autentik tetapi tidak dikenal/berubah format tidak boleh
        // hilang setelah retry provider habis. Simpan terkarantina tanpa indeks
        // korelasi; metadata akun menunjukkan tujuan konfigurasi, bukan klaim
        // bahwa akun di dalam payload cocok.
        $classified = is_object($decoded) && is_string($decoded->event ?? null)
            && preg_match('/\A[a-z0-9._-]{1,100}\z/D', $decoded->event) === 1
            && ($decoded->business_id ?? null) === $expectedBusiness;
        $eventName = $classified ? $decoded->event : '__unclassified__';
        // Indeks referensi sesi juga untuk event kedaluwarsa supaya upaya
        // ambigu dapat direkonsiliasi dari event yang terautentikasi ini.
        // Indeks payment_id untuk refund hanya petunjuk operator (payment_id
        // asli pembayaran awal); reference_id refund adalah referensi yang
        // berbeda dan sengaja tidak dicampur ke indeks referensi sesi.
        $reference = $classified && in_array($eventName, ['payment_session.completed', 'payment_session.expired'], true)
            ? $this->lookupId($decoded->data->reference_id ?? null, 64) : null;
        $paymentId = $classified && in_array($eventName, ['payment_session.completed', 'payment.capture', 'refund.succeeded', 'refund.failed'], true)
            ? $this->lookupId($decoded->data->payment_id ?? null, 128) : null;

        // Melarang transaksi luar agar keberhasilan tidak dilaporkan sebelum
        // transaksi yang menyimpan event benar-benar dicommit oleh metode ini.
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Inbox harus memulai transaksi baru.');
        }
        $fingerprint = hash('sha256', $body);
        try {
            return DB::transaction(function () use ($body, $eventName, $reference, $paymentId, $expectedBusiness, $fingerprint): array {
                $event = new RentalXenditWebhookEvent;
                $event->forceFill([
                    'environment' => 'test',
                    'event_name' => $eventName,
                    'business_id' => $expectedBusiness,
                    'body_sha256' => $fingerprint,
                    // Indeks hanyalah petunjuk, bukan bukti dana.
                    'session_reference_id' => $reference,
                    'provider_payment_id' => $paymentId,
                    'payload' => $body,
                    'state' => 'received',
                ])->save();

                return ['id' => (int) $event->id, 'duplicate' => false];
            }, 1);
        } catch (UniqueConstraintViolationException $error) {
            // Transaksi INSERT gagal sudah selesai/rollback. Cek ulang pada
            // transaksi baru dengan locking read; jangan menelan pelanggaran
            // unik lain atau memperlakukan hash sama sebagai bukti body sama.
            return DB::transaction(function () use ($body, $expectedBusiness, $fingerprint, $error): array {
                $event = RentalXenditWebhookEvent::query()
                    ->where('environment', 'test')->where('body_sha256', $fingerprint)
                    ->lockForUpdate()->first();
                if (! $event || $event->business_id !== $expectedBusiness || $event->payload !== $body) {
                    throw $error;
                }

                return ['id' => (int) $event->id, 'duplicate' => true];
            }, 1);
        }
    }

    private function lookupId(mixed $value, int $max): ?string
    {
        return is_string($value) && strlen($value) <= $max && preg_match('/\A[A-Za-z0-9_-]+\z/D', $value) === 1
            ? $value : null;
    }
}
