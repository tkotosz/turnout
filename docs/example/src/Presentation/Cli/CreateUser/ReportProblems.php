<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Example\Application\CreateUser\Error\Problem;
use Turnout\Console\Outcome;
use Turnout\Pipeline\Invalid;

/** Every problem of the input at once, by field, exit code 2: as the endpoint's 422. */
final readonly class ReportProblems
{
    /** @param Invalid<Problem> $invalid */
    public function __invoke(Invalid $invalid): Outcome
    {
        return Outcome::invalid(array_map(static fn (Problem $problem): string => $problem->what, $invalid->errors));
    }
}
