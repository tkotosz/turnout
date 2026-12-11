<?php

declare(strict_types=1);

namespace Example\Application\GetMyOrder\Data;

/** An order, asked for by the user signed in. */
final readonly class MyOrder
{
    public function __construct(public string $user, public int $id)
    {
    }
}
