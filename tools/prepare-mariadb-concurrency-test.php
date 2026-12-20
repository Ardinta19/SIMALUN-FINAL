<?php

/**
 * Persiapan sekali untuk database MariaDB yang BARU dan KOSONG.
 * Mode --check-empty-test-schema tidak menjalankan migrasi atau mengambil lock.
 * Mode --prepare-empty-test-schema menjalankan migrasi biasa, tanpa migrate:fresh,
 * rollback atau seeder. Jangan gunakan pada produksi atau database katalog.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\MariaDbIsolationGuard;

$mode = $argv[1] ?? '';
$confirmations = [
    '--check-empty-test-schema' => 'periksa-skemauji-berkah-uji-konkurensi',
    '--prepare-empty-test-schema' => 'siapkan-skemauji-berkah-uji-konkurensi',
];
if (PHP_SAPI !== 'cli' || $argc !== 2 || ! isset($confirmations[$mode])
    || getenv('SIMALUN_CONFIRM_TEST_SCHEMA') !== $confirmations[$mode]
    || getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "Pemeriksaan/persiapan ditolak: konfirmasi dan lingkungan uji diperlukan.\n");
    exit(1);
}

$root = dirname(__DIR__);
if (is_file($root.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Persiapan ditolak: config cache ditemukan.\n");
    exit(1);
}

$lockAcquired = false;
$connection = null;
$exitCode = 0;
$stage = 'pemeriksaan awal';
try {
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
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

    $connection = DB::connection('mysql');
    $server = $connection->selectOne('SELECT DATABASE() AS database_name, @@port AS port, @@datadir AS datadir, VERSION() AS version, @@default_storage_engine AS engine, @@SESSION.sql_mode AS sql_mode');
    $schema = $connection->selectOne('SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation_name FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
    $expectedDatadir = getenv('SIMALUN_EXPECTED_MARIADB_DATADIR');
    $expectedStorage = getenv('SIMALUN_GUARDED_TEST_STORAGE');
    $actualDatadir = realpath((string) ($server->datadir ?? ''));
    $expectedDatadir = is_string($expectedDatadir) ? realpath($expectedDatadir) : false;
    $actualStorage = realpath($app->storagePath());
    $expectedStorage = is_string($expectedStorage) ? realpath($expectedStorage) : false;
    $appRoot = realpath($root);

    $config = [
        // Mode dan konfirmasi yang sesuai telah diperiksa sebelum bootstrap.
        'confirmation' => MariaDbIsolationGuard::CONFIRMATION, 'environment' => $app->environment(),
        'cached' => $app->configurationIsCached(), 'connection' => config('database.default'),
        'driver' => $mysql['driver'], 'database' => $mysql['database'], 'host' => $mysql['host'],
        'port' => $mysql['port'], 'url' => $mysql['url'] ?? null, 'socket' => $mysql['unix_socket'] ?? null,
        'prefix' => $mysql['prefix'] ?? null, 'read_write' => isset($mysql['read']) || isset($mysql['write']),
        'strict' => $mysql['strict'], 'charset' => $mysql['charset'] ?? null, 'collation' => $mysql['collation'] ?? null,
        'expected_datadir' => $expectedDatadir, 'expected_storage' => $expectedStorage,
    ];
    $actual = [
        'database' => $server->database_name ?? null, 'port' => $server->port ?? null,
        'version' => $server->version ?? null, 'engine' => $server->engine ?? null,
        'charset' => $schema->charset ?? null, 'collation' => $schema->collation_name ?? null,
        'sql_mode' => $server->sql_mode ?? null, 'datadir' => $actualDatadir,
        'storage' => $actualStorage, 'application_root' => $appRoot,
    ];

    $inventory = static function () use ($connection): array {
        $data = $connection->selectOne('SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()) AS tables_views, (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()) AS triggers, (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()) AS routines, (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()) AS events');
        // SHOW FULL TABLES juga harus kosong. Inventaris bergantung privilege;
        // tetap diperlukan konfirmasi bahwa skema baru dan penulis lain berhenti.
        $tables = $connection->select('SHOW FULL TABLES FROM `berkah_uji_konkurensi`');
        return [
            'tables_views' => max((int) ($data->tables_views ?? -1), count($tables)),
            'triggers' => (int) ($data->triggers ?? -1),
            'routines' => (int) ($data->routines ?? -1),
            'events' => (int) ($data->events ?? -1),
        ];
    };

    MariaDbIsolationGuard::assertSafe($config, $actual, $inventory());
    if ($mode === '--check-empty-test-schema') {
        fwrite(STDOUT, "Pemeriksaan Laravel/MariaDB selesai. Migrasi dan lock tidak dijalankan.\n");
        exit(0);
    }

    $lock = $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', ['simalun-prepare-berkah-uji-konkurensi']);
    if ((int) ($lock->acquired ?? 0) !== 1) {
        throw new RuntimeException('Persiapan lain sedang berlangsung.');
    }
    $lockAcquired = true;
    MariaDbIsolationGuard::assertSafe($config, $actual, $inventory());

    fwrite(STDOUT, "Target dan skema kosong diperiksa. Menjalankan migrasi biasa tanpa seeder.\n");
    $stage = 'migrasi';
    $exit = Artisan::call('migrate', ['--database' => 'mysql', '--no-interaction' => true]);
    if ($exit !== 0) {
        throw new RuntimeException('Migrasi melaporkan kegagalan.');
    }
    fwrite(STDOUT, "Migrasi selesai. Belum ada tes konkurensi atau pembayaran Xendit.\n");
} catch (Throwable $error) {
    // Jangan membocorkan kredensial, DSN, atau isi exception ke terminal/log.
    fwrite(STDERR, "Persiapan dihentikan pada tahap ".$stage." (".get_class($error)."). Jangan ulangi, rollback, atau hapus data; periksa target dan status migrasi terlebih dahulu.\n");
    $exitCode = 1;
} finally {
    if ($lockAcquired && $connection !== null) {
        try {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', ['simalun-prepare-berkah-uji-konkurensi']);
        } catch (Throwable) {
            // Koneksi putus akan melepas advisory lock di server.
        }
    }
}

exit($exitCode);
