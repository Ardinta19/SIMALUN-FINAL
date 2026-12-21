<?php

namespace App\Support;

/**
 * Gerbang aktivasi test-mode Xendit. Seluruh sakelar internal harus true dan
 * kredensial harus terisi. Secret key wajib berbentuk key pengembangan/test
 * Xendit: dokumentasi resmi menyebut key test diawali `xnd_development_`
 * dan key live diawali `xnd_production_`. Key live (atau bentuk lain)
 * ditolak di sini agar konfigurasi yang salah tidak membuka alur pelanggan.
 *
 * True di sini tetap BUKAN bukti scheduler hidup, webhook valid, database
 * uji terisolasi, atau kesiapan menerima uang sungguhan.
 */
final class XenditTestFeature
{
    /** Awalan resmi secret key test-mode Xendit. */
    public const TEST_SECRET_PREFIX = 'xnd_development_';

    public static function enabled(): bool
    {
        foreach ([
            'internal_customer_enabled', 'internal_reservation_enabled', 'internal_dispatch_enabled',
            'internal_webhook_enabled', 'internal_worker_enabled', 'internal_booking_enabled',
            'internal_booking_worker_enabled',
        ] as $key) {
            if (config('xendit.'.$key) !== true) {
                return false;
            }
        }
        foreach (['internal_business_id', 'internal_callback_token'] as $key) {
            if (! is_string(config('xendit.'.$key)) || config('xendit.'.$key) === '') {
                return false;
            }
        }

        return self::isTestSecretKey(config('xendit.internal_secret_key'));
    }

    /**
     * Apakah nilai ini berbentuk secret key test Xendit? Pemeriksaan bentuk
     * defensif saja: tidak membuktikan key masih berlaku, pemilik akun, atau
     * izin produk/catatan pada key tersebut.
     */
    public static function isTestSecretKey(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        // Spasi/kontrol dan titik dua tidak pernah sah pada key; titik dua
        // juga akan merusak BasicAuth username:password.
        if (preg_match('/[\x00-\x20\x7f:]/', $value) === 1) {
            return false;
        }
        // Tolak eksplisit bentuk live walau awalan testnya ditiru sebagian.
        if (str_starts_with($value, 'xnd_production_')) {
            return false;
        }

        return str_starts_with($value, self::TEST_SECRET_PREFIX)
            && strlen($value) > strlen(self::TEST_SECRET_PREFIX) + 8;
    }
}
