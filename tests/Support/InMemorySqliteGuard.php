<?php

namespace Tests\Support;

use PDO;
use RuntimeException;

/** Fail closed before a test can run destructive database setup. */
final class InMemorySqliteGuard
{
    public static function assertSafe(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new RuntimeException('PDO tes bukan SQLite.');
        }

        // SQLite bisa membuat schema internal "temp" setelah koneksi dipakai.
        // Tetap tolak seluruh ATTACH, bahkan database tambahan dalam memori.
        $schemas = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_OBJ);
        $seen = [];
        foreach ($schemas as $schema) {
            $name = $schema->name ?? null;
            if (! in_array($name, ['main', 'temp'], true)
                || isset($seen[$name]) || ($schema->file ?? null) !== '') {
                throw new RuntimeException('PDO SQLite memiliki schema tambahan atau database berbasis file.');
            }
            $seen[$name] = true;
        }

        if (! isset($seen['main'])) {
            throw new RuntimeException('Schema utama SQLite tidak ditemukan.');
        }

        $foreignKeys = $pdo->query('PRAGMA foreign_keys')->fetch(PDO::FETCH_OBJ);
        if ((int) ($foreignKeys->foreign_keys ?? 0) !== 1) {
            throw new RuntimeException('Foreign key PDO SQLite tidak aktif.');
        }
    }
}
