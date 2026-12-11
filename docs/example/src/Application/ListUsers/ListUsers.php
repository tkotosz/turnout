<?php

declare(strict_types=1);

namespace Example\Application\ListUsers;

use Example\Application\ListUsers\Component\ListAll;
use Example\Application\ListUsers\Data\AllUsers;
use Example\Domain\User;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Every user, by name. */
final readonly class ListUsers
{
    /** @return Pipeline<AllUsers, list<User>, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AllUsers::class, 'List users')
            ->pipe(ListAll::class);
    }
}
