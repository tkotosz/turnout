<?php

declare(strict_types=1);

namespace Example\Application\GetOrder;

use Example\Application\GetOrder\Component\FindUsersOrder;
use Example\Application\GetOrder\Data\OrderOfUser;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** An order of a user; not found is an error the caller answers. */
final readonly class GetOrder
{
    /** @return Pipeline<OrderOfUser, Order, OrderNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OrderOfUser::class, 'Get an order')
            ->pipe(FindUsersOrder::class);
    }
}
