<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\GetOrder;

use Example\Application\GetOrder\Component\FindUsersOrder;
use Example\Application\GetOrder\Data\OrderOfUser;
use Example\Domain\Order;
use Example\Domain\OrderNotFound;
use Example\Infrastructure\InMemoryOrders;
use PHPUnit\Framework\TestCase;

/** The rule: an order is found under its owner's name only. */
final class FindUsersOrderTest extends TestCase
{
    public function testTheUsersOwnOrderIsFound(): void
    {
        $order = new Order(7, 'ada', 'tea');

        self::assertSame($order, new FindUsersOrder(new InMemoryOrders([$order]))(new OrderOfUser('ada', 7)));
    }

    public function testAnotherUsersOrderIsNotFound(): void
    {
        $find = new FindUsersOrder(new InMemoryOrders([new Order(7, 'ada', 'tea')]));

        self::assertEquals(new OrderNotFound(7), $find(new OrderOfUser('alan', 7)));
    }
}
