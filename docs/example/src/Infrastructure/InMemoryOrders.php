<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\Orders;

/** Orders kept in memory, those given to begin with. */
final readonly class InMemoryOrders implements Orders
{
    /** @param list<Order> $orders */
    public function __construct(private array $orders = [])
    {
    }

    public function find(int $id): Order|OrderNotFound
    {
        foreach ($this->orders as $order) {
            if ($order->id === $id) {
                return $order;
            }
        }

        return new OrderNotFound($id);
    }
}
