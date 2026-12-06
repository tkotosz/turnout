<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\DomainError;
use Pipeline\NoThrow;

final readonly class UserAlreadyExists implements DomainError
{
    #[NoThrow]
    public function __construct(public string $email)
    {
    }
}
