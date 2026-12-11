<?php

declare(strict_types=1);

namespace Example\Application\AddRows;

use Example\Application\AddRows\Component\AddToOrder;
use Example\Application\AddRows\Data\NewRows;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Rows added to an order. */
final readonly class AddRows
{
    /** @return Pipeline<NewRows, Order, OrderNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewRows::class, 'Add rows')
            ->pipe(AddToOrder::class);
    }
}
