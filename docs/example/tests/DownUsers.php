<?php

declare(strict_types=1);

namespace Example\Tests;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Domain\Users;
use RuntimeException;

/** Users whose store is down, as a database can be: every call throws. */
final class DownUsers implements Users
{
    public function find(string $name): User|UserNotFound
    {
        throw new RuntimeException('the database is down');
    }

    public function all(): array
    {
        throw new RuntimeException('the database is down');
    }

    public function add(User $user): User|NameTaken
    {
        throw new RuntimeException('the database is down');
    }

    public function remove(string $name): void
    {
        throw new RuntimeException('the database is down');
    }
}
