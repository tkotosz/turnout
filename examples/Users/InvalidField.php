<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\DomainError;

/** A field of a sign-up that is not right, and what to tell the person. */
final readonly class InvalidField implements DomainError
{
    public function __construct(public string $field, public string $problem)
    {
    }
}
