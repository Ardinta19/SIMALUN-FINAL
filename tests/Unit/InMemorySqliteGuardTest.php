<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\InMemorySqliteGuard;

class InMemorySqliteGuardTest extends TestCase
{
    private function memoryDatabase(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    public function test_accepts_memory_database_with_or_without_sqlite_temp_schema(): void
    {
        $pdo = $this->memoryDatabase();
        InMemorySqliteGuard::assertSafe($pdo);
        $pdo->exec('CREATE TEMP TABLE guard_test (id INTEGER)');
        InMemorySqliteGuard::assertSafe($pdo);
        $this->assertTrue(true);
    }

    public function test_rejects_attached_database_even_when_it_is_in_memory(): void
    {
        $pdo = $this->memoryDatabase();
        $pdo->exec("ATTACH DATABASE ':memory:' AS other");
        $this->expectException(RuntimeException::class);
        InMemorySqliteGuard::assertSafe($pdo);
    }

    public function test_rejects_disabled_foreign_keys(): void
    {
        $pdo = $this->memoryDatabase();
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $this->expectException(RuntimeException::class);
        InMemorySqliteGuard::assertSafe($pdo);
    }

    public function test_rejects_a_file_backed_main_database(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'simalun-guard-');
        if ($path === false) {
            $this->fail('Tidak dapat membuat file sementara khusus pengujian.');
        }

        $pdo = null;
        $weak = null;
        try {
            $pdo = new PDO('sqlite:'.$path);
            $weak = \WeakReference::create($pdo);
            $pdo->exec('PRAGMA foreign_keys = ON');
            try {
                InMemorySqliteGuard::assertSafe($pdo);
                $this->fail('Database berbasis file harus ditolak.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('berbasis file', $error->getMessage());
            }
        } finally {
            // Trace exception dapat menyimpan argumen PDO. Windows tidak
            // mengizinkan file SQLite dihapus sampai semua referensi dilepas.
            unset($error);
            $pdo = null;
            if ($weak !== null && $weak->get() !== null) {
                $this->fail('Koneksi SQLite sementara masih digunakan; file tidak dihapus.');
            }
            unlink($path);
        }

        $this->assertNull($weak?->get(), 'Koneksi SQLite sementara harus dilepas.');
    }
}
