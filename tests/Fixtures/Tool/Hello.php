<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `hello`: text lines, no tags. */
#[Command('hello', 'Says hello')]
final readonly class Hello
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Hello')
            ->pipe(static fn (NoInput $input): Outcome => Outcome::text('hello', 'world'))
            ->pipeError(SomethingBroke::class);
    }
}
