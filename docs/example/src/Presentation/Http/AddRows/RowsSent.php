<?php

declare(strict_types=1);

namespace Example\Presentation\Http\AddRows;

use CuyZ\Valinor\Mapper\Http\FromBody;
use Example\Domain\OrderRow;

/** The request: the order's number from the route, and the rows, the whole body (a JSON list). */
final readonly class RowsSent
{
    /** @param list<OrderRow> $rows */
    public function __construct(public int $id, #[FromBody(asRoot: true)] public array $rows)
    {
    }
}
