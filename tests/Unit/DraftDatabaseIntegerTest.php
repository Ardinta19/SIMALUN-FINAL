<?php

namespace Tests\Unit;

use App\Support\DraftDatabaseInteger;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DraftDatabaseIntegerTest extends TestCase
{
    public static function validCases(): array
    {
        return [
            'integer one' => [1, 1],
            'string one' => ['1', 1],
            'amount string' => ['100000000', 100000000],
            'max integer' => [PHP_INT_MAX, PHP_INT_MAX],
            'max string' => [(string) PHP_INT_MAX, PHP_INT_MAX],
        ];
    }

    #[DataProvider('validCases')]
    public function test_accepts_only_exact_positive_integers(mixed $value, int $expected): void
    {
        $this->assertSame($expected, DraftDatabaseInteger::positive($value));
    }

    public static function invalidCases(): array
    {
        return [
            'zero' => [0], 'zero string' => ['0'], 'negative' => [-1],
            'negative string' => ['-1'], 'leading zero' => ['01'], 'plus' => ['+1'],
            'leading space' => [' 1'], 'trailing space' => ['1 '], 'newline' => ["1\n"],
            'decimal' => ['1.0'], 'exponent' => ['1e3'], 'corrupt suffix' => ['123abc'],
            'floating point' => [1.0], 'boolean' => [true], 'null' => [null],
            'array' => [[]], 'empty' => [''],
            'overflow same length' => [str_repeat('9', strlen((string) PHP_INT_MAX))],
            'overflow longer' => [(string) PHP_INT_MAX.'0'],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_refuses_ambiguous_or_out_of_range_values(mixed $value): void
    {
        $this->expectException(DomainException::class);
        DraftDatabaseInteger::positive($value);
    }
}
