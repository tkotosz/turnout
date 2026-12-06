<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\DomainError;

final readonly class InvalidRequest implements DomainError
{
    public function __construct(public string $why)
    {
    }
}
