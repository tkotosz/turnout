<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Error;

use Turnout\Pipeline\DomainError;

/** What is not right in a field, to tell the person; which field comes from validateAll. */
final readonly class Problem implements DomainError
{
    public function __construct(public string $what)
    {
    }
}
