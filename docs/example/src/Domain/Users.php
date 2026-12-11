<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where users are kept. */
interface Users
{
    public function find(string $name): User|UserNotFound;

    /** @return list<User> every user, by name */
    public function all(): array;

    /** Keeps a new user; one whose name is taken is not. */
    public function add(User $user): User|NameTaken;

    /** Forgets the user of this name, if there is one. */
    public function remove(string $name): void;
}
