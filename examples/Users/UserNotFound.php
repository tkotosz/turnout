<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\DomainError;

final readonly class UserNotFound implements DomainError
{
    public function __construct(public string $name)
    {
    }
}
