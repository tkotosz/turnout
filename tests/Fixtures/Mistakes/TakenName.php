<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Mistakes;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** A command named like Symfony's `list`. */
#[Command('list', 'Lists something else')]
final readonly class TakenName
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Taken name')
            ->pipe(static fn (NoInput $input): Outcome => Outcome::text('listed'))
            ->pipeError(SomethingBroke::class);
    }
}
