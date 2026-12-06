<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final readonly class User
{
    public function __construct(public string $name, public string $email)
    {
    }
}
