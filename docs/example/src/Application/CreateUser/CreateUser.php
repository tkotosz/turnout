<?php

declare(strict_types=1);

namespace Example\Application\CreateUser;

use Example\Application\CreateUser\Component\CheckEmail;
use Example\Application\CreateUser\Component\CheckName;
use Example\Application\CreateUser\Component\SaveUser;
use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Invalid;
use Turnout\Pipeline\Pipeline;

/** A new user: every field checked at once (validateAll), the user made of what they gave, then kept. */
final readonly class CreateUser
{
    /** @return Pipeline<NewUser, User, Invalid<Problem>|NameTaken|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewUser::class, 'Create a user')
            ->pipe(Pipeline::validateAll([
                'name' => Pipeline::for(NewUser::class)->pipe(CheckName::class),
                'email' => Pipeline::for(NewUser::class)->pipe(CheckEmail::class),
            ], into: User::class))
            ->pipe(SaveUser::class);
    }
}
