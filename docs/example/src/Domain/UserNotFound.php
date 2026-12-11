<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** No user of this name is kept. */
final readonly class UserNotFound implements DomainError
{
    public function __construct(public string $name)
    {
    }
}
