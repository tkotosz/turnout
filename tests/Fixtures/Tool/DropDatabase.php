<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `db:drop`: a write command, failing with an exit code of its own. */
#[Command('db:drop', 'Drops the database', tags: [Kind::Write])]
final readonly class DropDatabase
{
    public const int NOT_LOGGED_IN = 3;

    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Drop the database')
            ->pipe(static fn (NoInput $input): Outcome => Outcome::failure('Not logged in')
                ->exitingWith(self::NOT_LOGGED_IN))
            ->pipeError(SomethingBroke::class);
    }
}
