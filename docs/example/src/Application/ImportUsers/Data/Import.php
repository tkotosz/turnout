<?php

declare(strict_types=1);

namespace Example\Application\ImportUsers\Data;

/** The users to import, in their order. */
final readonly class Import
{
    /** @param list<Row> $rows */
    public function __construct(public array $rows)
    {
    }
}
