<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** The order is someone else's. */
final readonly class NotYourOrder implements DomainError
{
    public function __construct(public int $id)
    {
    }
}
