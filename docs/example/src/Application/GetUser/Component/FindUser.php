<?php

declare(strict_types=1);

namespace Example\Application\GetUser\Component;

use Example\Application\GetUser\Data\UserName;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Domain\Users;

/** The user of that name, or not found. */
final readonly class FindUser
{
    public function __construct(private Users $users)
    {
    }

    public function __invoke(UserName $wanted): User|UserNotFound
    {
        return $this->users->find($wanted->name);
    }
}
