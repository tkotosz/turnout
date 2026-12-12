<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Follow;

use Generator;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Progress;

final readonly class Stubborn
{
    /** @return Generator<int, Progress, mixed, Outcome> */
    #[Effects]
    public function __invoke(NoInput $input): Generator
    {
        for ($n = 1;; ++$n) {
            yield new Progress($n);
            usleep(20_000);
        }
    }
}
