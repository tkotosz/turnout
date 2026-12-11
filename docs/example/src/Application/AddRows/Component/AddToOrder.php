<?php

declare(strict_types=1);

namespace Example\Application\AddRows\Component;

use Example\Application\AddRows\Data\NewRows;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\Orders;

/** The rows added to the order; to an order there isn't, nothing is kept. */
final readonly class AddToOrder
{
    public function __construct(private Orders $orders)
    {
    }

    public function __invoke(NewRows $new): Order|OrderNotFound
    {
        return $this->orders->addRows($new->order, $new->rows);
    }
}
