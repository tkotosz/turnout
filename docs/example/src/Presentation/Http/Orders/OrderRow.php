<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

/** A row of an order: a product, and how many. */
final readonly class OrderRow
{
    /**
     * @param non-empty-string $product
     * @param positive-int $quantity
     */
    public function __construct(public string $product, public int $quantity = 1)
    {
    }
}
