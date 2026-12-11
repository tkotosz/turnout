<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where orders are kept. */
interface Orders
{
    public function find(int $id): Order|OrderNotFound;
}
