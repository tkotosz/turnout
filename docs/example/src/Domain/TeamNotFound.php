<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** No team of this number. */
final readonly class TeamNotFound implements DomainError
{
    public function __construct(public int $id)
    {
    }
}
