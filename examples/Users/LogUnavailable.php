<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\DomainError;
use Turnout\NoThrow;

/** The conflict could not be logged: it holds the conflict, so it can still be answered. */
final readonly class LogUnavailable implements DomainError
{
    #[NoThrow]
    public function __construct(public UserAlreadyExists $conflict, public string $why)
    {
    }
}
