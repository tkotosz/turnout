<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Follow;

use Generator;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;

final readonly class Follow
{
    /** @return Generator<int, Line, mixed, Outcome> */
    #[Effects]
    public function __invoke(NoInput $input): Generator
    {
        for ($n = 1;; ++$n) {
            if ((yield from Ask::for(new Line("line $n"))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $n lines");
            }
            usleep(20_000);
        }
    }
}
