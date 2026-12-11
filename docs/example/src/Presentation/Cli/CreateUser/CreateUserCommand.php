<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Example\Application\CreateUser\CreateUser;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** users:create <name> <email>: the CreateUser use case, as POST /users runs it, from the command line. */
#[Command('users:create', 'Creates a user')]
final readonly class CreateUserCommand
{
    /** @return Pipeline<CreateUserInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CreateUserInput::class, 'Create a user command')
            ->pipe(ToNewUser::class)
            ->pipe(CreateUser::class)
            ->pipe(SayCreated::class)
            ->pipeError(ReportProblems::class)
            ->pipeError(ReportNameTaken::class)
            ->pipeError(SomethingBroke::class);
    }
}
