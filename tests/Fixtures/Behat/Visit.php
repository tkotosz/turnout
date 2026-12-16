<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A visit: counted. */
final readonly class Visit
{
    /** @return Pipeline<Visitor, int, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Visitor::class, 'Visit')->pipe(CountVisit::class);
    }
}
