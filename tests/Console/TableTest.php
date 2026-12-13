<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Table;

final class TableTest extends TestCase
{
    public function testRowsKeyedByColumnTakeTheFirstRowsKeysAsColumns(): void
    {
        $table = Table::of([['name' => 'ada', 'age' => 36], ['age' => 85, 'name' => 'grace']]);

        self::assertEquals(new Table(['name', 'age'], [['ada', 36], ['grace', 85]]), $table, 'in the columns\' order');
        self::assertSame([['name' => 'ada', 'age' => 36], ['name' => 'grace', 'age' => 85]], $table->keyed());
    }

    public function testColumnsNamedByNumbersStayNames(): void
    {
        $table = Table::of([['2026' => 'ada', 'name' => 'x']]);

        self::assertSame(['2026', 'name'], $table->columns, 'PHP keys an array by number: still names');
        self::assertSame([['2026' => 'ada', 'name' => 'x']], $table->keyed());
    }

    public function testARowWithANumberColumnTheOthersLackIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Row 2 has 7, not a column (name)');

        Table::of([['name' => 'ada'], ['name' => 'grace', '7' => 'x']]);
    }

    public function testColumnsGivenChooseTheOrderAndNameAnEmptyTablesColumns(): void
    {
        self::assertEquals(
            new Table(['age', 'name'], [[36, 'ada']]),
            Table::of([['name' => 'ada', 'age' => 36]], ['age', 'name']),
        );
        self::assertEquals(new Table(['name'], []), Table::of([], ['name']));
    }

    public function testARowLackingAColumnIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Row 2 has no age');

        Table::of([['name' => 'ada', 'age' => 36], ['name' => 'grace']]);
    }

    public function testARowWithAColumnTheOthersLackIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Row 2 has email, not a column (name)');

        Table::of([['name' => 'ada'], ['name' => 'grace', 'email' => 'g@example.com']]);
    }

    public function testARowWithTheWrongNumberOfValuesIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Row 1 has 1 values for 2 columns (name, age)');

        new Table(['name', 'age'], [['ada']]);
    }
}
