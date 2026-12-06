<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final readonly class SaveUser
{
    public function __construct(private Users $users)
    {
    }

    public function __invoke(User $user): User|UserAlreadyExists
    {
        return $this->users->add($user);
    }
}
