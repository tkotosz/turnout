<?php

declare(strict_types=1);

namespace Example\Application\GetMyOrder;

use Example\Application\GetMyOrder\Component\FindMyOrder;
use Example\Application\GetMyOrder\Data\MyOrder;
use Example\Domain\NotYourOrder;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The signed-in user's order; someone else's is NotYourOrder. */
final readonly class GetMyOrder
{
    /** @return Pipeline<MyOrder, Order, OrderNotFound|NotYourOrder|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MyOrder::class, 'Get my order')
            ->pipe(FindMyOrder::class);
    }
}
