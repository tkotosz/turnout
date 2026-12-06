<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\DomainError;
use Pipeline\NoThrow;

/** The conflict could not be logged: it holds the conflict, so it can still be answered. */
final readonly class LogUnavailable implements DomainError
{
    #[NoThrow]
    public function __construct(public UserAlreadyExists $conflict, public string $why)
    {
    }
}
