<?php

namespace Tests\Support;

use RuntimeException;

/** Pemeriksaan murni untuk persiapan skema uji, bukan pengaman produksi. */
final class MariaDbIsolationGuard
{
    public const DATABASE = 'berkah_uji_konkurensi';
    public const CONFIRMATION = 'siapkan-skemauji-berkah-uji-konkurensi';

    /**
     * Nilai config/actual hanya metadata non-rahasia; jangan sertakan kredensial.
     * Pengecekan ini tidak dapat mencegah proses lain yang tidak bekerja sama
     * mengubah skema setelah inventarisasi; hentikan seluruh penulis lain.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $actual
     * @param array<string, mixed> $objects
     */
    public static function assertSafe(array $config, array $actual, array $objects): void
    {
        self::assertTargetSafe($config, $actual);

        foreach (['tables_views', 'triggers', 'routines', 'events'] as $type) {
            if (! array_key_exists($type, $objects) || ! is_int($objects[$type]) || $objects[$type] !== 0) {
                throw new RuntimeException('Skema uji tidak kosong atau inventaris tidak lengkap.');
            }
        }
    }

    /** Pemeriksaan target saja; tidak menyatakan skema kosong. */
    public static function assertTargetSafe(array $config, array $actual): void
    {
        if (($config['confirmation'] ?? null) !== self::CONFIRMATION
            || ($config['environment'] ?? null) !== 'testing'
            || ($config['cached'] ?? null) !== false
            || ($config['connection'] ?? null) !== 'mysql'
            || ($config['driver'] ?? null) !== 'mysql'
            || ($config['database'] ?? null) !== self::DATABASE
            || ($config['host'] ?? null) !== '127.0.0.1'
            || (string) ($config['port'] ?? '') !== '3306'
            || ! empty($config['url']) || ! empty($config['socket'])
            || ! empty($config['prefix']) || ! empty($config['read_write'])
            || ($config['charset'] ?? null) !== 'utf8mb4'
            || ($config['collation'] ?? null) !== 'utf8mb4_unicode_ci'
            || ($config['strict'] ?? null) !== true) {
            throw new RuntimeException('Konfigurasi database uji tidak memenuhi pengaman.');
        }

        if (($actual['database'] ?? null) !== self::DATABASE
            || (int) ($actual['port'] ?? 0) !== 3306
            || ! is_string($actual['version'] ?? null)
            || stripos($actual['version'], 'mariadb') === false
            || strcasecmp((string) ($actual['engine'] ?? ''), 'InnoDB') !== 0
            || ($actual['charset'] ?? null) !== 'utf8mb4'
            || ($actual['collation'] ?? null) !== 'utf8mb4_unicode_ci'
            || ! preg_match('/(?:^|,)(?:STRICT_TRANS_TABLES|STRICT_ALL_TABLES)(?:,|$)/i', (string) ($actual['sql_mode'] ?? ''))
            || ! self::samePath($actual['datadir'] ?? null, $config['expected_datadir'] ?? null)) {
            throw new RuntimeException('Server MariaDB tidak cocok dengan target uji.');
        }

        if (! self::samePath($actual['storage'] ?? null, $config['expected_storage'] ?? null)
            || self::overlaps($actual['storage'] ?? null, $actual['application_root'] ?? null)) {
            throw new RuntimeException('Storage sementara tidak terisolasi dari aplikasi.');
        }
    }

    /**
     * Normalisasi COUNT dari PDO; nilai yang hilang atau tidak valid harus
     * ditolak, bukan disamakan dengan inventaris kosong.
     *
     * @return array{tables_views: int, triggers: int, routines: int, events: int}
     */
    public static function inventoryFromQuery(mixed $row, int $visibleTables): array
    {
        if (! is_object($row) || $visibleTables < 0) {
            throw new RuntimeException('Inventaris skema tidak lengkap.');
        }

        $counts = [];
        foreach (['tables_views', 'triggers', 'routines', 'events'] as $type) {
            $value = $row->{$type} ?? null;
            if ((! is_int($value) && ! is_string($value))
                || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
                throw new RuntimeException('Inventaris skema tidak lengkap.');
            }
            $counts[$type] = (int) $value;
        }
        $counts['tables_views'] = max($counts['tables_views'], $visibleTables);

        return $counts;
    }

    private static function samePath(mixed $left, mixed $right): bool
    {
        return is_string($left) && $left !== '' && is_string($right) && $right !== ''
            && self::normalized($left) === self::normalized($right);
    }

    private static function overlaps(mixed $left, mixed $right): bool
    {
        if (! is_string($left) || $left === '' || ! is_string($right) || $right === '') {
            return true;
        }
        $left = self::normalized($left);
        $right = self::normalized($right);

        return $left === $right || str_starts_with($left.'/', $right.'/') || str_starts_with($right.'/', $left.'/');
    }

    private static function normalized(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }
}
