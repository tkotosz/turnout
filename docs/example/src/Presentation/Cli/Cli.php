<?php

declare(strict_types=1);

namespace Example\Presentation\Cli;

use Example\Presentation\Cli\CreateUser\CreateUserCommand;
use Example\Presentation\Cli\RemoveUsers\RemoveUsersCommand;
use Turnout\Console\Commands;

/** The application's console commands, which vendor/bin/turnout lists. */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [
            CreateUserCommand::class,
            RemoveUsersCommand::class,
        ];
    }
}
