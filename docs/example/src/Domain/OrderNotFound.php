<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** No order of this number, or none of the user asked about. */
final readonly class OrderNotFound implements DomainError
{
    public function __construct(public int $id)
    {
    }
}
