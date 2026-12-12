<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Component;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\Users;

/** Keeps the new user; one whose name is taken is not. */
final readonly class SaveUser
{
    public function __construct(private Users $users)
    {
    }

    public function __invoke(User $user): User|NameTaken
    {
        return $this->users->add($user);
    }
}
