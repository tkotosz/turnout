<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where users are kept. */
interface Users
{
    public function find(string $name): User|UserNotFound;

    /** Keeps a new user; one whose name is taken is not. */
    public function add(User $user): User|NameTaken;
}
