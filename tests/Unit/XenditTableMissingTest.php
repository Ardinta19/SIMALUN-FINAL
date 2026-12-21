<?php

namespace Tests\Unit;

use App\Support\XenditTableMissing;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditTableMissingTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'sqlite exact event table' => ['sqlite', 'rental_xendit_webhook_events', ['HY000', 1, 'no such table: rental_xendit_webhook_events'], true],
            'sqlite main event table' => ['sqlite', 'rental_xendit_webhook_events', ['HY000', 1, 'no such table: main.rental_xendit_webhook_events'], true],
            'mysql exact event table' => ['mysql', 'rental_xendit_webhook_events', ['42S02', 1146, "Table 'app.rental_xendit_webhook_events' doesn't exist"], true],
            'mariadb exact event table' => ['mariadb', 'rental_xendit_webhook_events', ['42S02', 1146, "Table 'app.rental_xendit_webhook_events' doesn't exist"], true],
            'another table' => ['mysql', 'rental_xendit_webhook_events', ['42S02', 1146, "Table 'app.rental_xendit_attempts' doesn't exist"], false],
            'permission' => ['mysql', 'rental_xendit_webhook_events', ['42000', 1142, 'SELECT denied'], false],
            'connection' => ['mysql', 'rental_xendit_webhook_events', ['HY000', 2006, 'server gone'], false],
            'unknown driver' => ['pgsql', 'rental_xendit_webhook_events', ['42P01', 0, 'undefined table'], false],
            'unapproved table' => ['sqlite', 'users', ['HY000', 1, 'no such table: users'], false],
            'similar table' => ['sqlite', 'rental_xendit_webhook_events', ['HY000', 1, 'no such table: rental_xendit_webhook_events_old'], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_only_specific_approved_missing_tables_allow_fallback(string $driver, string $table, array $info, bool $expected): void
    {
        $previous = new PDOException('test');
        $previous->errorInfo = $info;
        $error = new QueryException('test', 'test query', [], $previous);
        $this->assertSame($expected, XenditTableMissing::matches($error, $driver, $table));
    }
}
