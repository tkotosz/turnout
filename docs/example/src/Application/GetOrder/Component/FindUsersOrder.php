<?php

declare(strict_types=1);

namespace Example\Application\GetOrder\Component;

use Example\Application\GetOrder\Data\OrderOfUser;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\Orders;

/** The order, when it is the user's: another user's order is not found under this one's name. */
final readonly class FindUsersOrder
{
    public function __construct(private Orders $orders)
    {
    }

    public function __invoke(OrderOfUser $wanted): Order|OrderNotFound
    {
        $order = $this->orders->find($wanted->id);

        return $order instanceof Order && $order->owner !== $wanted->name ? new OrderNotFound($wanted->id) : $order;
    }
}
