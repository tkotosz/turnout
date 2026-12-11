<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** A user of this name is kept already. */
final readonly class NameTaken implements DomainError
{
    public function __construct(public string $name)
    {
    }
}
