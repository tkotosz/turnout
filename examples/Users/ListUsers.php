<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final readonly class ListUsers
{
    public function __construct(private Users $users)
    {
    }

    /** @return list<User> */
    public function __invoke(Request $request): array
    {
        return $this->users->all();
    }
}
