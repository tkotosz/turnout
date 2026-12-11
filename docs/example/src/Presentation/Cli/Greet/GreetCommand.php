<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\Greet;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** hello:greet <name> [--times N]: a greeting, as many times as asked. */
#[Command('hello:greet', 'Greets someone')]
final readonly class GreetCommand
{
    /** @return Pipeline<GreetInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GreetInput::class, 'Greet command')
            ->pipe(Greet::class)
            ->pipeError(ReportTooFew::class)
            ->pipeError(SomethingBroke::class);
    }
}
