<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/** Hanya untuk kueri langsung pada satu tabel yang ada dalam allowlist. */
final class XenditTableMissing
{
    public static function matches(QueryException $error, string $driver, string $table): bool
    {
        if (! in_array($table, [
            'rental_xendit_attempts', 'rental_xendit_webhook_events',
            'rental_xendit_receipts', 'rental_xendit_receipt_captures', 'rental_xendit_bookings',
        ], true)) {
            return false;
        }
        $info = $error->errorInfo ?? null;
        if (! is_array($info)) {
            return false;
        }
        $state = (string) ($info[0] ?? '');
        $code = (int) ($info[1] ?? 0);
        $message = (string) ($info[2] ?? '');
        $name = preg_quote($table, '/');
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return $state === '42S02' && $code === 1146
                && preg_match("/\\ATable '[^']+\\.{$name}' doesn't exist\\z/i", $message) === 1;
        }
        if ($driver === 'sqlite') {
            return $state === 'HY000' && $code === 1
                && preg_match('/\Ano such table: (?:main\.)?'.$name.'\z/i', $message) === 1;
        }

        return false;
    }
}
