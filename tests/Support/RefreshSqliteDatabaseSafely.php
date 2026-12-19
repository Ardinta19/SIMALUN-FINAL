<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guard untuk kelas tes yang menggunakan migrate:fresh melalui RefreshDatabase.
 * Tidak melindungi kelas lain atau tes MySQL khusus. Pemeriksaan storage
 * bersifat opsional dan hanya aktif bila SIMALUN_GUARDED_TEST_STORAGE diisi.
 */
trait RefreshSqliteDatabaseSafely
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $expectedStorage = getenv('SIMALUN_GUARDED_TEST_STORAGE');
        if ($expectedStorage !== false && $expectedStorage !== '') {
            $expectedPath = realpath($expectedStorage);
            $actualPath = realpath(storage_path());
            if ($expectedPath === false || $actualPath === false
                || (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($expectedPath, $actualPath) !== 0 : $expectedPath !== $actualPath)) {
                throw new RuntimeException('Storage tes tidak cocok dengan direktori terisolasi yang diminta.');
            }
        }

        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || ! empty(config('database.connections.sqlite.url'))
            || config('database.connections.sqlite.foreign_key_constraints') !== true) {
            throw new RuntimeException('Tes ini hanya boleh memakai SQLite :memory: dengan foreign key aktif dan tanpa DB_URL.');
        }

        $connection = DB::connection('sqlite');
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Koneksi tes bukan SQLite :memory:.');
        }
        InMemorySqliteGuard::assertSafe($connection->getPdo());

        // RefreshDatabase bisa memulihkan PDO dari tes lain sebelum migrasi.
        $cached = RefreshDatabaseState::$inMemoryConnections['sqlite'] ?? null;
        if ($cached !== null) {
            InMemorySqliteGuard::assertSafe($cached);
        }
    }
}
