<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** Someone with this email address is in the team already. */
final readonly class AlreadyMember implements DomainError
{
    public function __construct(public string $email)
    {
    }
}
