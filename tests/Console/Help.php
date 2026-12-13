<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** A command taking a name Symfony's console has: refused. */
#[Command('help', 'Not the help')]
final readonly class Help
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class)->pipe(static fn (NoInput $input): Outcome => Outcome::text('no'))
            ->pipeError(SomethingBroke::class);
    }
}
