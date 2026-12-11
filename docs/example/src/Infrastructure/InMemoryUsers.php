<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Domain\Users;

/** Users kept in memory, for as long as the process runs. */
final class InMemoryUsers implements Users
{
    /** @var array<string, User> by name */
    private array $users = [];

    public function find(string $name): User|UserNotFound
    {
        return $this->users[$name] ?? new UserNotFound($name);
    }

    public function all(): array
    {
        $users = $this->users;
        ksort($users);

        return array_values($users);
    }

    public function add(User $user): User|NameTaken
    {
        if (isset($this->users[$user->name])) {
            return new NameTaken($user->name);
        }

        return $this->users[$user->name] = $user;
    }

    public function remove(string $name): void
    {
        unset($this->users[$name]);
    }
}
