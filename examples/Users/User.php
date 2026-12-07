<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

final readonly class User
{
    #[NoThrow]
    public function __construct(public string $name, public string $email)
    {
    }
}
