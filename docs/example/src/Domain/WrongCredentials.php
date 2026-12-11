<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** The name or the password is wrong; which one is not said. */
final readonly class WrongCredentials implements DomainError
{
    public function __construct(public string $name)
    {
    }
}
