<?php

namespace Tests\Unit;

use App\Support\XenditAttemptTable;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditAttemptTableTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'mysql missing table' => ['mysql', ['42S02', 1146, "Table 'db.rental_xendit_attempts' doesn't exist"], true],
            'mariadb missing table' => ['mariadb', ['42S02', 1146, "Table 'db.rental_xendit_attempts' doesn't exist"], true],
            'mysql another missing table' => ['mysql', ['42S02', 1146, "Table 'db.rental_payments' doesn't exist"], false],
            'mysql unverified message' => ['mysql', ['42S02', 1146, 'table missing'], false],
            'mysql permission denied' => ['mysql', ['42000', 1142, 'SELECT denied'], false],
            'mysql connection problem' => ['mysql', ['HY000', 2006, 'server went away'], false],
            'mysql different code' => ['mysql', ['42S02', 9999, 'table missing'], false],
            'sqlite exact table' => ['sqlite', ['HY000', 1, 'no such table: rental_xendit_attempts'], true],
            'sqlite main schema' => ['sqlite', ['HY000', 1, 'no such table: main.rental_xendit_attempts'], true],
            'sqlite another table' => ['sqlite', ['HY000', 1, 'no such table: rental_payments'], false],
            'sqlite similarly named table' => ['sqlite', ['HY000', 1, 'no such table: rental_xendit_attempts_old'], false],
            'sqlite wrong code' => ['sqlite', ['HY000', 5, 'no such table: rental_xendit_attempts'], false],
            'sqlite wrong state' => ['sqlite', ['42000', 1, 'no such table: rental_xendit_attempts'], false],
            'unknown driver' => ['pgsql', ['42P01', 0, 'undefined table'], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_only_exact_known_missing_table_errors_allow_legacy_fallback(string $driver, array $info, bool $expected): void
    {
        $previous = new PDOException('test failure');
        $previous->errorInfo = $info;
        $error = new QueryException('test', 'select * from rental_xendit_attempts', [], $previous);
        $this->assertSame($expected, XenditAttemptTable::isMissing($error, $driver));
    }

    public function test_missing_error_info_is_not_treated_as_missing_table(): void
    {
        $error = new QueryException('test', 'select * from rental_xendit_attempts', [], new PDOException('test'));
        $this->assertFalse(XenditAttemptTable::isMissing($error, 'sqlite'));
    }
}
