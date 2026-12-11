<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\Greet;

use Turnout\Console\Outcome;

/** A usage problem of the option, exit code 2. */
final readonly class ReportTooFew
{
    public function __invoke(TooFew $e): Outcome
    {
        return Outcome::invalid(['times' => "at least 1, not $e->times"]);
    }
}
