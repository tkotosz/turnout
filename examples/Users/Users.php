<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** Where users are kept: in memory, for the example; it can be down, as a database can. */
final class Users
{
    /** @param array<string, User> $byName */
    public function __construct(private array $byName = [], private bool $up = true)
    {
    }

    public function add(User $user): User|UserAlreadyExists
    {
        if (!$this->up) {
            throw new \RuntimeException('the user store is down');
        }
        foreach ($this->byName as $known) {
            if ($known->email === $user->email) {
                return new UserAlreadyExists($user->email);
            }
        }
        $this->byName[$user->name] = $user;

        return $user;
    }

    /** @return list<User> */
    public function all(): array
    {
        return array_values($this->byName);
    }

    public function find(string $name): User|UserNotFound
    {
        return $this->byName[$name] ?? new UserNotFound($name);
    }
}
