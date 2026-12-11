<?php

declare(strict_types=1);

namespace Example\Application\GetOrder\Data;

/** An order of a user, by its number. */
final readonly class OrderOfUser
{
    /** @param non-empty-string $name */
    public function __construct(public string $name, public int $id)
    {
    }
}
