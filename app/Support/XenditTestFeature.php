<?php

namespace App\Support;

/**
 * Gerbang internal khusus pembangunan/test. Tidak ada environment variable
 * publik untuk mengaktifkan fitur; true bukan bukti key benar-benar test,
 * scheduler hidup, webhook valid, atau kesiapan menerima uang sungguhan.
 */
final class XenditTestFeature
{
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
        foreach (['internal_business_id', 'internal_secret_key', 'internal_callback_token'] as $key) {
            if (! is_string(config('xendit.'.$key)) || config('xendit.'.$key) === '') {
                return false;
            }
        }

        return true;
    }
}
