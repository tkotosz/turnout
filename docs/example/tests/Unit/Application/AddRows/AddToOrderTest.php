<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\AddRows;

use Example\Application\AddRows\Component\AddToOrder;
use Example\Application\AddRows\Data\NewRows;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Domain\OrderRow;
use Example\Infrastructure\InMemoryOrders;
use PHPUnit\Framework\TestCase;

/** The rule: rows go to an order there is; to one there isn't, nothing is kept. */
final class AddToOrderTest extends TestCase
{
    public function testTheRowsAreAddedToTheOrder(): void
    {
        $orders = new InMemoryOrders([new Order(7, 'ada', 'tea', [new OrderRow('tea')])]);

        $order = new AddToOrder($orders)(new NewRows(7, [new OrderRow('milk', 2)]));

        self::assertEquals(new Order(7, 'ada', 'tea', [new OrderRow('tea'), new OrderRow('milk', 2)]), $order);
        self::assertEquals($order, $orders->find(7));
    }

    public function testAnOrderThereIsNotIsNotFound(): void
    {
        $add = new AddToOrder(new InMemoryOrders());

        self::assertEquals(new OrderNotFound(9), $add(new NewRows(9, [new OrderRow('tea')])));
    }
}
