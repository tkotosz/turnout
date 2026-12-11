<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ImportUsers;

use Example\Application\ImportUsers\Data\Import;
use Example\Application\ImportUsers\Data\Row;

/** The rows read from the body, as the use case's command. */
final readonly class ToImport
{
    /** @param list<Row> $rows */
    public function __invoke(array $rows): Import
    {
        return new Import($rows);
    }
}
