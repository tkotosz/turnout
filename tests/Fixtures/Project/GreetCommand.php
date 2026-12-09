<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `hello:greet`: the greeting on the command line; fewer than once is a usage error. */
#[Command('hello:greet', 'Greets someone')]
final readonly class GreetCommand
{
    /** @return Pipeline<GreetInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GreetInput::class, 'Greet command')
            ->pipe(Greetings::class)
            ->pipeError(static fn (TooFew $e): Outcome => Outcome::invalid(['times' => "at least 1, not $e->times"]))
            ->pipeError(SomethingBroke::class);
    }
}
