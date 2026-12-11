<?php

declare(strict_types=1);

namespace Example\Domain;

/** The users' passwords, kept so they can be checked, never read back. */
interface Passwords
{
    public function matches(string $name, string $password): bool;
}
