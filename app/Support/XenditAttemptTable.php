<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/** Hanya untuk kueri langsung pada rental_xendit_attempts, bukan join. */
final class XenditAttemptTable
{
    /**
     * Kenali hanya galat tabel belum dimigrasi yang spesifik. Kegagalan izin,
     * koneksi, skema lain, atau driver yang tidak dikenal harus diteruskan.
     * Fallback ini bukan bukti bahwa provider tidak punya sesi eksternal.
     */
    public static function isMissing(QueryException $error, string $driver): bool
    {
        return XenditTableMissing::matches($error, $driver, 'rental_xendit_attempts');
    }
}
