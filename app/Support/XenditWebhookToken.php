<?php

namespace App\Support;

/**
 * Pemeriksaan token webhook Xendit; endpoint HTTP masih tertutup secara default.
 *
 * Pemanggil wajib mengambil semua nilai header x-callback-token tanpa
 * menggabungkan atau menormalkan isinya, dan tidak boleh mencatat nilai token.
 * Pemeriksaan ini saja tidak memvalidasi transaksi atau payload webhook.
 */
final class XenditWebhookToken
{
    /** @param array<mixed> $headerValues */
    public static function matches(?string $configuredToken, array $headerValues): bool
    {
        if ($configuredToken === null || $configuredToken === '' || strlen($configuredToken) > 4096 || count($headerValues) !== 1) {
            return false;
        }

        $received = reset($headerValues);
        if (! is_string($received) || $received === '' || strlen($received) > 4096) {
            return false;
        }

        return hash_equals($configuredToken, $received);
    }
}
