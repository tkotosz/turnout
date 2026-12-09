<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Turnout\Console\Commands;

/** The project's console commands. */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [GreetCommand::class];
    }
}
