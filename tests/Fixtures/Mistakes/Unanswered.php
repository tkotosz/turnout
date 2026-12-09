<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Mistakes;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A command whose pipeline ends with an error: nothing checks a command's class statically. */
#[Command('mistakes:unanswered', 'Leaves an error')]
final readonly class Unanswered
{
    /** @return Pipeline<NoInput, never, Missing|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Unanswered')
            ->pipe(static fn (NoInput $input): Missing => new Missing());
    }
}
