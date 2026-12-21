<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * Transport Payment Session POST dan GET untuk ID yang diketahui; belum
 * dipanggil aplikasi dan tidak menyimpan transaksi. Respons kandidat maupun
 * observasi GET bukan bukti pembayaran. Jangan aktifkan alur pelanggan sebelum
 * protokol reservasi, event durable, alokasi, dan rekonsiliasi diterapkan.
 */
final class XenditSessionClient
{
    private const ENDPOINT = 'https://api.xendit.co/sessions';

    /** @var list<string> Host checkout yang tercantum pada contoh dokumentasi. */
    private const CHECKOUT_HOSTS = ['checkout.xendit.co', 'checkout-staging.xendit.co', 'xen.to', 'dev.xen.to'];

    public function __construct(private readonly string $secretKey, private readonly string $businessId)
    {
        // Validasi format defensif saja: ini TIDAK membuktikan key adalah test.
        if ($secretKey === '' || strlen($secretKey) > 4096 || preg_match('/[\x00-\x20\x7f:]/', $secretKey)) {
            throw new InvalidArgumentException('Konfigurasi kunci Xendit tidak valid.');
        }
        if ($businessId === '' || strlen($businessId) > 255 || preg_match('/[\x00-\x20\x7f]/', $businessId)) {
            throw new InvalidArgumentException('Konfigurasi akun Xendit tidak valid.');
        }
    }

    /** Jangan menampilkan kredensial atau identitas akun ketika objek di-debug. */
    public function __debugInfo(): array
    {
        return [];
    }

    /** Jangan membolehkan objek berkredensial masuk ke antrean/serialisasi. */
    public function __serialize(): array
    {
        throw new \LogicException('Klien Xendit tidak boleh diserialisasi.');
    }

    public function __unserialize(array $data): void
    {
        throw new \LogicException('Klien Xendit tidak boleh dideserialisasi.');
    }

    /**
     * Satu POST, tanpa retry. Semua hasil selain respons 201 yang lolos
     * pemeriksaan diperlakukan sebagai tidak diketahui, BUKAN gagal definitif.
     *
     * @return array{outcome: 'unknown'}|array{outcome: 'candidate', session_id: string, checkout_url: string}
     */
    public function create(string $reference, int $amount): array
    {
        $payload = XenditSessionPayload::make($reference, $amount);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($this->secretKey, '')
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false, 'verify' => true])
                ->post(self::ENDPOINT, $payload);

            if ($response->status() !== 201) {
                return ['outcome' => 'unknown'];
            }

            $body = $response->json();
            if (! is_array($body) || ! $this->validCandidate($body, $reference, $amount)) {
                return ['outcome' => 'unknown'];
            }

            return [
                'outcome' => 'candidate',
                'session_id' => $body['payment_session_id'],
                'checkout_url' => $body['payment_link_url'],
            ];
        } catch (Throwable) {
            // Jangan meneruskan exception, body, header, URL atau kredensial ke
            // pemanggil/log; request mungkin sudah diterima provider.
            return ['outcome' => 'unknown'];
        }
    }

    /**
     * Satu GET untuk sesi yang ID-nya sudah diketahui. Hasil hanya observasi,
     * bukan bukti penerimaan dana, izin membebaskan kapasitas, atau rekonsiliasi.
     * Tidak mencari ulang sesi yang POST-nya ambigu dan belum menghasilkan ID.
     *
     * @return array{outcome: 'unknown'}|array{outcome: 'observed', status: string, payment_id: ?string, payment_request_id: ?string}
     */
    public function inspect(string $sessionId, string $reference, int $amount): array
    {
        XenditSessionPayload::make($reference, $amount);
        if (! $this->validProviderId($sessionId)) {
            throw new InvalidArgumentException('Identitas sesi tidak valid.');
        }

        try {
            $response = Http::acceptJson()
                ->withBasicAuth($this->secretKey, '')
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false, 'verify' => true])
                ->get(self::ENDPOINT.'/'.$sessionId);
            if ($response->status() !== 200) {
                return ['outcome' => 'unknown'];
            }
            $body = $response->json();
            if (! is_array($body) || ! $this->validObservation($body, $sessionId, $reference, $amount)) {
                return ['outcome' => 'unknown'];
            }
            $paymentId = $body['payment_id'] ?? null;
            $requestId = $body['payment_request_id'] ?? null;
            if (($paymentId !== null && ! $this->validProviderId($paymentId))
                || ($requestId !== null && ! $this->validProviderId($requestId))
                || ($body['status'] === 'COMPLETED' && ($paymentId === null || $requestId === null))) {
                return ['outcome' => 'unknown'];
            }

            return ['outcome' => 'observed', 'status' => $body['status'], 'payment_id' => $paymentId, 'payment_request_id' => $requestId];
        } catch (Throwable) {
            return ['outcome' => 'unknown'];
        }
    }

    /** @param array<mixed> $body */
    private function validObservation(array $body, string $sessionId, string $reference, int $amount): bool
    {
        $value = $body['amount'] ?? null;
        $amountMatches = is_int($value) ? $value === $amount : (is_float($value) && is_finite($value) && $value === (float) $amount);

        return ($body['payment_session_id'] ?? null) === $sessionId
            && ($body['reference_id'] ?? null) === $reference
            && ($body['business_id'] ?? null) === $this->businessId
            && ($body['currency'] ?? null) === 'IDR'
            && ($body['country'] ?? null) === 'ID'
            && ($body['session_type'] ?? null) === 'PAY'
            && ($body['mode'] ?? null) === 'PAYMENT_LINK'
            && in_array($body['status'] ?? null, ['ACTIVE', 'COMPLETED', 'EXPIRED', 'CANCELED'], true)
            && $amountMatches;
    }

    private function validProviderId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) === 1;
    }

    /** @param array<mixed> $body */
    private function validCandidate(array $body, string $reference, int $amount): bool
    {
        $id = $body['payment_session_id'] ?? null;
        $value = $body['amount'] ?? null;
        $amountMatches = is_int($value) ? $value === $amount : (is_float($value) && is_finite($value) && $value === (float) $amount);

        return is_string($id)
            && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) === 1
            && ($body['reference_id'] ?? null) === $reference
            && ($body['business_id'] ?? null) === $this->businessId
            && ($body['currency'] ?? null) === 'IDR'
            && ($body['country'] ?? null) === 'ID'
            && ($body['session_type'] ?? null) === 'PAY'
            && ($body['mode'] ?? null) === 'PAYMENT_LINK'
            && ($body['status'] ?? null) === 'ACTIVE'
            && $amountMatches
            && self::validCheckoutUrl($body['payment_link_url'] ?? null);
    }

    public static function validCheckoutUrl(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f]/', $value)) {
            return false;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($value);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), self::CHECKOUT_HOSTS, true);
    }
}
