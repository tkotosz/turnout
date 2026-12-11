<?php

declare(strict_types=1);

namespace Example\Application\AddRows\Data;

use Example\Domain\OrderRow;

/** Rows to add to an order. */
final readonly class NewRows
{
    /** @param list<OrderRow> $rows */
    public function __construct(public int $order, public array $rows)
    {
    }
}
