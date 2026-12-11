<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\Greet;

use Turnout\Console\Outcome;

/** The greeting, as many times as asked; fewer than once is TooFew. */
final readonly class Greet
{
    public function __invoke(GreetInput $in): Outcome|TooFew
    {
        return $in->times < 1
            ? new TooFew($in->times)
            : Outcome::text(...array_fill(0, $in->times, "Hello, $in->name!"));
    }
}
