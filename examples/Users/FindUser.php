<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final readonly class FindUser
{
    public function __construct(private Users $users)
    {
    }

    public function __invoke(Request $request): User|UserNotFound
    {
        return $this->users->find(substr($request->path, strlen('/users/')));
    }
}
