<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

final readonly class FindUser
{
    /** @param string $prefix the path before the user's name */
    public function __construct(private Users $users, private string $prefix = '/users/')
    {
    }

    public function __invoke(Request $request): User|UserNotFound
    {
        return $this->users->find(substr($request->path, strlen($this->prefix)));
    }
}
