<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\MariaDbIsolationGuard;

class MariaDbIsolationGuardTest extends TestCase
{
    private function validInput(): array
    {
        return [
            ['confirmation' => MariaDbIsolationGuard::CONFIRMATION, 'environment' => 'testing',
                'cached' => false, 'connection' => 'mysql', 'driver' => 'mysql',
                'database' => MariaDbIsolationGuard::DATABASE, 'host' => '127.0.0.1', 'port' => '3306',
                'url' => null, 'socket' => '', 'prefix' => '', 'read_write' => false, 'strict' => true,
                'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
                'expected_datadir' => '/database/server/', 'expected_storage' => '/temporary/run-1'],
            ['database' => MariaDbIsolationGuard::DATABASE, 'port' => 3306, 'version' => '10.11.19-MariaDB',
                'engine' => 'InnoDB', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
                'sql_mode' => 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO',
                'datadir' => '/database/server/', 'storage' => '/temporary/run-1', 'application_root' => '/application/project'],
            ['tables_views' => 0, 'triggers' => 0, 'routines' => 0, 'events' => 0],
        ];
    }

    public function test_accepts_only_explicitly_confirmed_empty_isolated_target(): void
    {
        [$config, $actual, $objects] = $this->validInput();
        MariaDbIsolationGuard::assertSafe($config, $actual, $objects);
        $this->assertTrue(true);
    }

    public function test_target_check_does_not_claim_the_existing_schema_is_empty(): void
    {
        [$config, $actual] = $this->validInput();
        MariaDbIsolationGuard::assertTargetSafe($config, $actual);
        $this->assertTrue(true);
    }

    public static function unsafeConfigurations(): array
    {
        return [
            ['confirmation', ''], ['environment', 'production'], ['cached', true], ['connection', 'sqlite'],
            ['driver', 'sqlite'], ['database', 'berkah_katalog_baru'], ['host', 'localhost'], ['port', '3307'],
            ['url', 'mysql://override'], ['socket', '/tmp/other.sock'], ['prefix', 'other_'],
            ['read_write', true], ['strict', false], ['charset', 'latin1'], ['collation', 'utf8mb4_general_ci'],
            ['expected_datadir', '/other/database'],
            ['expected_storage', '/other/storage'],
        ];
    }

    #[DataProvider('unsafeConfigurations')]
    public function test_rejects_unsafe_configuration(string $key, mixed $value): void
    {
        [$config, $actual, $objects] = $this->validInput();
        $config[$key] = $value;
        $this->expectException(RuntimeException::class);
        MariaDbIsolationGuard::assertSafe($config, $actual, $objects);
    }

    public static function unsafeServerFacts(): array
    {
        return [
            ['database', 'berkah_katalog_baru'], ['port', 3307], ['version', '8.0 MySQL'],
            ['engine', 'MyISAM'], ['charset', 'latin1'], ['collation', 'utf8mb4_general_ci'],
            ['sql_mode', 'NO_ENGINE_SUBSTITUTION'], ['datadir', '/other/database'],
            ['storage', '/application/project/storage'], ['application_root', '/temporary'],
        ];
    }

    #[DataProvider('unsafeServerFacts')]
    public function test_rejects_wrong_server_or_overlapping_storage(string $key, mixed $value): void
    {
        [$config, $actual, $objects] = $this->validInput();
        $actual[$key] = $value;
        $this->expectException(RuntimeException::class);
        MariaDbIsolationGuard::assertSafe($config, $actual, $objects);
    }

    #[DataProvider('databaseObjects')]
    public function test_rejects_existing_or_unknown_schema_objects(string $type): void
    {
        [$config, $actual, $objects] = $this->validInput();
        $objects[$type] = 1;
        $this->expectException(RuntimeException::class);
        MariaDbIsolationGuard::assertSafe($config, $actual, $objects);
    }

    public function test_rejects_missing_inventory(): void
    {
        [$config, $actual, $objects] = $this->validInput();
        unset($objects['routines']);
        $this->expectException(RuntimeException::class);
        MariaDbIsolationGuard::assertSafe($config, $actual, $objects);
    }

    public function test_inventory_accepts_database_count_strings_and_uses_larger_table_count(): void
    {
        $row = (object) ['tables_views' => '0', 'triggers' => '0', 'routines' => 0, 'events' => '0'];
        $this->assertSame(
            ['tables_views' => 2, 'triggers' => 0, 'routines' => 0, 'events' => 0],
            MariaDbIsolationGuard::inventoryFromQuery($row, 2)
        );
    }

    #[DataProvider('invalidInventoryRows')]
    public function test_inventory_rejects_unknown_or_invalid_counts(mixed $row, int $visibleTables): void
    {
        $this->expectException(RuntimeException::class);
        MariaDbIsolationGuard::inventoryFromQuery($row, $visibleTables);
    }

    public static function invalidInventoryRows(): array
    {
        $valid = ['tables_views' => '0', 'triggers' => '0', 'routines' => '0', 'events' => '0'];

        return [
            [null, 0],
            [(object) array_diff_key($valid, ['tables_views' => true]), 0],
            [(object) array_replace($valid, ['triggers' => null]), 0],
            [(object) array_replace($valid, ['routines' => 'bad']), 0],
            [(object) array_replace($valid, ['events' => '-1']), 0],
            [(object) array_replace($valid, ['tables_views' => false]), 0],
            [(object) $valid, -1],
        ];
    }

    public static function databaseObjects(): array
    {
        return [['tables_views'], ['triggers'], ['routines'], ['events']];
    }
}
