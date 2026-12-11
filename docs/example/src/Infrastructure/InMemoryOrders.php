<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\Orders;

/** Orders kept in memory, those given to begin with. */
final class InMemoryOrders implements Orders
{
    /** @var array<int, Order> by number */
    private array $orders = [];

    /** @param list<Order> $orders */
    public function __construct(array $orders = [])
    {
        foreach ($orders as $order) {
            $this->orders[$order->id] = $order;
        }
    }

    public function find(int $id): Order|OrderNotFound
    {
        return $this->orders[$id] ?? new OrderNotFound($id);
    }

    public function addRows(int $id, array $rows): Order|OrderNotFound
    {
        $order = $this->find($id);

        return $order instanceof Order ? $this->orders[$id] = $order->withRows($rows) : $order;
    }
}
