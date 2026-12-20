<?php

/**
 * Pemeriksaan awal row lock pada dua koneksi MariaDB uji.
 * Tidak menjalankan migrasi, seeder, INSERT, UPDATE, DELETE atau COMMIT.
 * Ini bukan tes konkurensi pembayaran/voucher atau bukti kesiapan gateway.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\MariaDbIsolationGuard;

if (PHP_SAPI !== 'cli' || $argc !== 2 || $argv[1] !== '--check-two-connections'
    || getenv('APP_ENV') !== 'testing'
    || getenv('SIMALUN_CONFIRM_ROW_LOCK_TEST') !== 'uji-lock-berkah-uji-konkurensi') {
    fwrite(STDERR, "Uji lock ditolak: konfirmasi dan lingkungan uji diperlukan.\n");
    exit(1);
}

$root = dirname(__DIR__);
$connections = [];
$stage = 'pemeriksaan awal';
$exitCode = 0;
try {
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    if ($app->configurationIsCached()) {
        throw new RuntimeException('Config cache ditemukan.');
    }
    $app->make(Kernel::class)->bootstrap();

    $mysql = config('database.connections.mysql');
    if (! is_array($mysql) || config('database.default') !== 'mysql'
        || ($mysql['driver'] ?? null) !== 'mysql'
        || ($mysql['database'] ?? null) !== MariaDbIsolationGuard::DATABASE
        || ($mysql['host'] ?? null) !== '127.0.0.1' || (string) ($mysql['port'] ?? '') !== '3306'
        || ! empty($mysql['url']) || ! empty($mysql['unix_socket']) || ! empty($mysql['prefix'])
        || isset($mysql['read']) || isset($mysql['write']) || ($mysql['strict'] ?? null) !== true
        || $app->configurationIsCached() || ! $app->environment('testing')) {
        throw new RuntimeException('Konfigurasi awal tidak memenuhi pengaman.');
    }

    // Salinan konfigurasi membuat koneksi fisik kedua, bukan alias PDO yang sama.
    config(['database.connections.simalun_lock_probe' => $mysql]);
    $first = DB::connection('mysql');
    $second = DB::connection('simalun_lock_probe');
    $connections = [$first, $second];

    $expectedDatadir = getenv('SIMALUN_EXPECTED_MARIADB_DATADIR');
    $expectedStorage = getenv('SIMALUN_GUARDED_TEST_STORAGE');
    $config = [
        // Konfirmasi khusus uji ini diperiksa sebelum bootstrap.
        'confirmation' => MariaDbIsolationGuard::CONFIRMATION,
        'environment' => $app->environment(), 'cached' => $app->configurationIsCached(),
        'connection' => config('database.default'), 'driver' => $mysql['driver'],
        'database' => $mysql['database'], 'host' => $mysql['host'], 'port' => $mysql['port'],
        'url' => $mysql['url'] ?? null, 'socket' => $mysql['unix_socket'] ?? null,
        'prefix' => $mysql['prefix'] ?? null, 'read_write' => isset($mysql['read']) || isset($mysql['write']),
        'strict' => $mysql['strict'], 'charset' => $mysql['charset'] ?? null,
        'collation' => $mysql['collation'] ?? null,
        'expected_datadir' => is_string($expectedDatadir) ? realpath($expectedDatadir) : false,
        'expected_storage' => is_string($expectedStorage) ? realpath($expectedStorage) : false,
    ];

    $ids = [];
    foreach ($connections as $connection) {
        $server = $connection->selectOne('SELECT CONNECTION_ID() AS connection_id, DATABASE() AS database_name, @@port AS port, @@datadir AS datadir, VERSION() AS version, @@default_storage_engine AS engine, @@SESSION.sql_mode AS sql_mode');
        $schema = $connection->selectOne('SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation_name FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
        $actual = [
            'database' => $server->database_name ?? null, 'port' => $server->port ?? null,
            'version' => $server->version ?? null, 'engine' => $server->engine ?? null,
            'charset' => $schema->charset ?? null, 'collation' => $schema->collation_name ?? null,
            'sql_mode' => $server->sql_mode ?? null, 'datadir' => realpath((string) ($server->datadir ?? '')),
            'storage' => realpath($app->storagePath()), 'application_root' => realpath($root),
        ];
        MariaDbIsolationGuard::assertTargetSafe($config, $actual);
        $id = $server->connection_id ?? null;
        if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id) || (int) $id < 1) {
            throw new RuntimeException('Identitas koneksi tidak valid.');
        }
        $ids[] = (string) $id;
    }
    if ($ids[0] === $ids[1] || $first->getPdo() === $second->getPdo()) {
        throw new RuntimeException('Dua koneksi fisik diperlukan.');
    }

    $table = $first->selectOne("SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations' AND TABLE_TYPE = 'BASE TABLE'");
    if (strcasecmp((string) ($table->engine ?? ''), 'InnoDB') !== 0) {
        throw new RuntimeException('Tabel migrations bukan InnoDB.');
    }
    $primary = $first->selectOne("SELECT COUNT(*) AS total, SUM(COLUMN_NAME = 'id' AND SEQ_IN_INDEX = 1) AS id_column FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations' AND INDEX_NAME = 'PRIMARY'");
    if ((int) ($primary->total ?? 0) !== 1 || (int) ($primary->id_column ?? 0) !== 1) {
        throw new RuntimeException('Kunci utama migrations tidak sesuai.');
    }
    $rows = $first->select('SELECT id FROM `migrations` WHERE migration = ?', ['0001_01_01_000000_create_users_table']);
    $rowId = $rows[0]->id ?? null;
    if (count($rows) !== 1 || (! is_int($rowId) && ! is_string($rowId))
        || ! ctype_digit((string) $rowId) || (int) $rowId < 1) {
        throw new RuntimeException('Baris migrasi acuan tidak ditemukan atau tidak unik.');
    }

    // Mengunci satu baris migrations berdasarkan PRIMARY KEY; tidak mengubahnya.
    // Batas waktu sesi menghindari menunggu tanpa batas bila ada proses lain.
    $stage = 'uji row lock';
    $first->statement('SET SESSION innodb_lock_wait_timeout = 3');
    $second->statement('SET SESSION innodb_lock_wait_timeout = 3');
    $first->beginTransaction();
    $locked = $first->selectOne('SELECT id, migration FROM `migrations` WHERE id = ? FOR UPDATE', [$rowId]);
    if ((string) ($locked->id ?? '') !== (string) $rowId
        || ($locked->migration ?? null) !== '0001_01_01_000000_create_users_table') {
        throw new RuntimeException('Baris acuan berubah.');
    }

    $second->beginTransaction();
    $blocked = false;
    try {
        $second->selectOne('SELECT id FROM `migrations` WHERE id = ? FOR UPDATE NOWAIT', [$rowId]);
    } catch (QueryException $error) {
        // MariaDB melaporkan NOWAIT yang terhalang dengan error 1205 / HY000.
        if (($error->errorInfo[0] ?? null) !== 'HY000' || (int) ($error->errorInfo[1] ?? 0) !== 1205) {
            throw $error;
        }
        $blocked = true;
    }
    if (! $blocked) {
        throw new RuntimeException('Koneksi kedua tidak terhalang oleh lock.');
    }
    $second->rollBack();
    $first->rollBack();

    $second->beginTransaction();
    $afterRelease = $second->selectOne('SELECT id FROM `migrations` WHERE id = ? FOR UPDATE NOWAIT', [$rowId]);
    if ((string) ($afterRelease->id ?? '') !== (string) $rowId) {
        throw new RuntimeException('Baris acuan tidak dapat dikunci setelah pelepasan.');
    }
    $second->rollBack();
    fwrite(STDOUT, "Dua koneksi berbeda: lock menghalangi koneksi kedua, lalu dilepas. Tidak ada perubahan data atau migrasi.\n");
} catch (Throwable $error) {
    // Jangan mencetak DSN, kredensial, SQL lengkap atau isi exception.
    fwrite(STDERR, "Uji dihentikan pada tahap ".$stage." (".get_class($error)."). Jangan jalankan migrasi atau pembersihan otomatis; kirim hasil ini untuk diperiksa.\n");
    $exitCode = 1;
} finally {
    foreach (array_reverse($connections) as $connection) {
        try {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        } catch (Throwable) {
            $exitCode = 1;
        }
    }
}

exit($exitCode);
