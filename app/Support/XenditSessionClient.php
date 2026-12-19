<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * Transport POST Payment Session; belum dipanggil aplikasi dan tidak menyimpan
 * transaksi. Respons kandidat bukan bukti pembayaran dan belum boleh dipakai
 * sebelum protokol reservasi dan rekonsiliasi diterapkan.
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
            && $this->validCheckoutUrl($body['payment_link_url'] ?? null);
    }

    private function validCheckoutUrl(mixed $value): bool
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
