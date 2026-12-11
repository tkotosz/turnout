<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\GetMyOrder;

use Example\Application\GetMyOrder\Component\FindMyOrder;
use Example\Application\GetMyOrder\Data\MyOrder;
use Example\Domain\NotYourOrder;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Infrastructure\InMemoryOrders;
use PHPUnit\Framework\TestCase;

/** The rule: someone else's order is NotYourOrder. */
final class FindMyOrderTest extends TestCase
{
    public function testOnlyTheOwnerGetsTheOrder(): void
    {
        $order = new Order(7, 'ada', 'tea');
        $find = new FindMyOrder(new InMemoryOrders([$order]));

        self::assertSame($order, $find(new MyOrder('ada', 7)));
        self::assertEquals(new NotYourOrder(7), $find(new MyOrder('alan', 7)));
        self::assertEquals(new OrderNotFound(9), $find(new MyOrder('ada', 9)));
    }
}
