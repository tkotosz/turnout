<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Example\Application\CreateUser\Data\NewUser;

/** The command line's input, as the use case's command. */
final readonly class ToNewUser
{
    public function __invoke(CreateUserInput $input): NewUser
    {
        return new NewUser($input->name, $input->email);
    }
}
