<?php

declare(strict_types=1);

namespace Example\Application\ListUsers\Component;

use Example\Application\ListUsers\Data\AllUsers;
use Example\Domain\User;
use Example\Domain\Users;

/** Every user, by name. */
final readonly class ListAll
{
    public function __construct(private Users $users)
    {
    }

    /** @return list<User> */
    public function __invoke(AllUsers $all): array
    {
        return $this->users->all();
    }
}
