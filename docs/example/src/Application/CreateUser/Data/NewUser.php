<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Data;

/** A new user as given, not checked yet: a field not given is empty. */
final readonly class NewUser
{
    public function __construct(public string $name = '', public string $email = '')
    {
    }
}
