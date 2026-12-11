<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where orders are kept. */
interface Orders
{
    public function find(int $id): Order|OrderNotFound;

    /** @param list<OrderRow> $rows */
    public function addRows(int $id, array $rows): Order|OrderNotFound;
}
