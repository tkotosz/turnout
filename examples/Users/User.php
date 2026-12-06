<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

final readonly class User
{
    #[NoThrow]
    public function __construct(public string $name, public string $email)
    {
    }
}
