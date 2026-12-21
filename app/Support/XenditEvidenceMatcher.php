<?php

namespace App\Support;

use DomainException;

/**
 * Korelasi konservatif data bukti untuk rancangan integrasi. Fungsi murni ini
 * TIDAK mengotentikasi webhook, mengambil data provider, menyimpan event,
 * mengalokasikan dana, memproses kas, atau mengaktifkan gateway.
 *
 * Pemanggil masa depan wajib mengotentikasi dan menyimpan masing-masing event
 * secara durable, menangani urutan/duplikasi, memverifikasi environment dan
 * identitas pembayaran di database, serta mengunci alokasi secara atomik. Data
 * yang cocok di sini saja BUKAN izin untuk menyatakan tagihan lunas.
 */
final class XenditEvidenceMatcher
{
    /**
     * Cocokkan satu session.completed dan satu payment.capture terhadap upaya
     * lokal yang sudah dibaca dengan aman. Nilai yang tidak dapat dibuktikan
     * ditahan untuk review, bukan ditafsirkan sebagai gagal atau dana hilang.
     *
     * @param array<string, mixed> $attempt Identitas dan nominal upaya lokal.
     * @param array<string, mixed> $session Event sesi dari sumber terverifikasi.
     * @param array<string, mixed> $payment Event pembayaran dari sumber terverifikasi.
     * @return array{payment_id: string, payment_request_id: string, capture_ids: list<string>, amount: int}
     * @throws DomainException Bila bukti belum lengkap atau bertentangan.
     */
    public static function match(array $attempt, array $session, array $payment): array
    {
        $business = self::identifier($attempt['business_id'] ?? null, 255);
        $reference = self::identifier($attempt['reference_id'] ?? null, 64);
        $sessionId = self::identifier($attempt['session_id'] ?? null, 128);
        $amount = self::amount($attempt['amount'] ?? null);
        if (($attempt['environment'] ?? null) !== 'test' || ($attempt['currency'] ?? null) !== 'IDR') {
            self::reject();
        }

        $s = $session['data'] ?? null;
        $p = $payment['data'] ?? null;
        if (! is_array($s) || ! is_array($p)
            || ($session['event'] ?? null) !== 'payment_session.completed'
            || ($payment['event'] ?? null) !== 'payment.capture'
            || ($session['business_id'] ?? null) !== $business
            || ($payment['business_id'] ?? null) !== $business
            || ($s['business_id'] ?? null) !== $business
            || ($p['business_id'] ?? null) !== $business
            || ($s['reference_id'] ?? null) !== $reference
            || ($s['payment_session_id'] ?? null) !== $sessionId
            || ($s['session_type'] ?? null) !== 'PAY'
            || ($s['mode'] ?? null) !== 'PAYMENT_LINK'
            || ($s['status'] ?? null) !== 'COMPLETED'
            || ($s['currency'] ?? null) !== 'IDR'
            || ($s['country'] ?? null) !== 'ID'
            || ($p['type'] ?? null) !== 'PAY'
            || ($p['status'] ?? null) !== 'SUCCEEDED'
            || ($p['currency'] ?? null) !== 'IDR'
            || ($p['country'] ?? null) !== 'ID'
            || ($p['capture_method'] ?? null) !== 'AUTOMATIC'
            || self::amount($s['amount'] ?? null) !== $amount
            || self::amount($p['request_amount'] ?? null) !== $amount) {
            self::reject();
        }

        $paymentId = self::identifier($s['payment_id'] ?? null, 128);
        $requestId = self::identifier($s['payment_request_id'] ?? null, 128);
        if (($p['payment_id'] ?? null) !== $paymentId || ($p['payment_request_id'] ?? null) !== $requestId) {
            self::reject();
        }

        $captures = $p['captures'] ?? null;
        if (! is_array($captures) || ! array_is_list($captures) || $captures === [] || count($captures) > 100) {
            self::reject();
        }
        $ids = [];
        $total = 0;
        foreach ($captures as $capture) {
            if (! is_array($capture)) {
                self::reject();
            }
            $id = self::identifier($capture['capture_id'] ?? null, 128);
            $value = self::amount($capture['capture_amount'] ?? null);
            $key = 'id:'.$id; // PHP mengubah key string numerik menjadi integer.
            if (isset($ids[$key]) || $value > $amount - $total) {
                self::reject();
            }
            $ids[$key] = $id;
            $total += $value;
        }
        if ($total !== $amount) {
            self::reject();
        }
        $captureIds = array_values($ids);
        sort($captureIds, SORT_STRING);

        return ['payment_id' => $paymentId, 'payment_request_id' => $requestId, 'capture_ids' => $captureIds, 'amount' => $amount];
    }

    private static function identifier(mixed $value, int $max): string
    {
        // Jangan menerima spasi, bentuk ambigu, atau data yang bisa memengaruhi
        // pembandingan collation/SQL. Pembatasan ini dapat menahan format baru.
        if (! is_string($value) || strlen($value) > $max || preg_match('/\A[A-Za-z0-9_-]+\z/D', $value) !== 1) {
            self::reject();
        }

        return $value;
    }

    private static function amount(mixed $value): int
    {
        if (is_float($value) && is_finite($value) && $value >= 1
            && $value <= XenditSessionPayload::MAX_AMOUNT && floor($value) === $value) {
            return (int) $value;
        }
        if (is_int($value) && $value >= 1 && $value <= XenditSessionPayload::MAX_AMOUNT) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A[1-9][0-9]{0,8}\z/D', $value) === 1
            && (int) $value <= XenditSessionPayload::MAX_AMOUNT) {
            return (int) $value;
        }
        self::reject();
    }

    private static function reject(): never
    {
        throw new DomainException('Bukti pembayaran memerlukan pemeriksaan.');
    }
}
