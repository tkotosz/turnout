<?php

declare(strict_types=1);

namespace Example\Application\GetUser;

use Example\Application\GetUser\Component\FindUser;
use Example\Application\GetUser\Data\UserName;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A user, by name; not found is an error the caller answers. */
final readonly class GetUser
{
    /** @return Pipeline<UserName, User, UserNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(UserName::class, 'Get a user')
            ->pipe(FindUser::class);
    }
}
