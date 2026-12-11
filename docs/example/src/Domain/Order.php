<?php

declare(strict_types=1);

namespace Example\Domain;

/** An order, and whose it is. */
final readonly class Order
{
    public function __construct(public int $id, public string $owner, public string $what)
    {
    }
}
