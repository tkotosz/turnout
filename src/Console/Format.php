<?php

declare(strict_types=1);

namespace Turnout\Console;

/**
 * How a command writes what it gives, chosen with `--format` (every command has it): for a person
 * (`text`), or for a program or an agent (`csv`, `json`): then the standard output holds only the
 * data, and every message goes to the error output.
 */
enum Format: string
{
    /** a table drawn as a table, text lines and `[OK]` blocks on the output */
    case Text = 'text';
    /** the table as CSV (a header row, RFC 4180); text lines when there is no table */
    case Csv = 'csv';
    /** the table as a JSON array of objects; text lines as a JSON array of strings when there is no table */
    case Json = 'json';
}
