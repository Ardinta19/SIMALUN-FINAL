<?php

namespace Tests\Support;

/** Anggaran untuk proses PHPUnit, bukan untuk server aplikasi. */
final class TestMemoryLimit
{
    public const MINIMUM = '512M';

    public static function needsIncrease(string $current): bool
    {
        // -1 berarti tak terbatas; jangan menurunkan batas yang sudah lebih tinggi.
        $bytes = ini_parse_quantity($current);

        return $bytes !== -1 && $bytes < 512 * 1024 * 1024;
    }

    public static function configure(): bool
    {
        $current = ini_get('memory_limit');
        if ($current === false) {
            return false;
        }

        if (! self::needsIncrease($current)) {
            return true;
        }

        return ini_set('memory_limit', self::MINIMUM) !== false;
    }
}
