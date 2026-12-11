<?php

declare(strict_types=1);

namespace Example\Application\GetMyOrder\Component;

use Example\Application\GetMyOrder\Data\MyOrder;
use Example\Domain\NotYourOrder;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\Orders;

/** The order, when it is theirs: the rule of who may see an order is the application's own. */
final readonly class FindMyOrder
{
    public function __construct(private Orders $orders)
    {
    }

    public function __invoke(MyOrder $wanted): Order|OrderNotFound|NotYourOrder
    {
        $order = $this->orders->find($wanted->id);

        return $order instanceof Order && $order->owner !== $wanted->user ? new NotYourOrder($wanted->id) : $order;
    }
}
