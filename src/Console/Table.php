<?php

declare(strict_types=1);

namespace Turnout\Console;

use LogicException;
use Tkotosz\NoThrow\NoThrow;

/**
 * Data a command gives: column names and rows, each row a value per column (a scalar or null).
 * `--format` decides how it is written: drawn as a table (`text`), as CSV with a header row
 * (`csv`), or as a JSON array of objects, column → value, the types kept (`json`).
 *
 *     Outcome::table(Table::of([
 *         ['kind' => 'proxy', 'port' => 1080, 'alive' => true],
 *         ['kind' => 'rabbitmq', 'port' => 15672, 'alive' => false],
 *     ]));
 */
final readonly class Table
{
    /**
     * @param list<string> $columns
     * @param list<list<scalar|null>> $rows each with a value per column, in the columns' order
     * @throws LogicException when a row has more or fewer values than there are columns
     */
    public function __construct(public array $columns, public array $rows = [])
    {
        foreach ($rows as $number => $row) {
            if (count($row) !== count($columns)) {
                throw new LogicException(sprintf(
                    'Row %d has %d values for %d columns (%s)',
                    $number + 1,
                    count($row),
                    count($columns),
                    implode(', ', $columns),
                ));
            }
        }
    }

    /**
     * A table of rows keyed by column: the columns are the first row's keys, or those given (for
     * an empty table, or to choose their order). A column named by a number (`'2026'`, which PHP
     * keeps as an integer key) is still a name.
     *
     * @param list<array<array-key, scalar|null>> $rows
     * @param list<string> $columns
     * @throws LogicException when a row lacks a column, or has one the others do not
     */
    public static function of(array $rows, array $columns = []): self
    {
        if ($columns === [] && $rows !== []) {
            $columns = array_map(strval(...), array_keys($rows[0]));
        }
        $values = [];
        foreach ($rows as $number => $row) {
            $extra = array_diff(array_map(strval(...), array_keys($row)), $columns);
            if ($extra !== []) {
                throw new LogicException(sprintf(
                    'Row %d has %s, not a column (%s)',
                    $number + 1,
                    implode(', ', $extra),
                    implode(', ', $columns),
                ));
            }
            $values[] = array_map(
                static fn (string $column): string|int|float|bool|null => array_key_exists($column, $row)
                    ? $row[$column]
                    : throw new LogicException(sprintf('Row %d has no %s', $number + 1, $column)),
                $columns,
            );
        }

        return new self($columns, $values);
    }

    /**
     * The rows keyed by column, as JSON writes them (a column named by a number is an integer key,
     * as PHP keeps it, and a name in JSON).
     *
     * @return list<array<array-key, scalar|null>>
     */
    #[NoThrow]
    public function keyed(): array
    {
        $keyed = [];
        foreach ($this->rows as $row) {
            $values = [];
            foreach ($this->columns as $index => $column) {
                $values[$column] = $row[$index] ?? null;
            }
            $keyed[] = $values;
        }

        return $keyed;
    }
}
