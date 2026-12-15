<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor's name checked, their visit counted. */
final readonly class Visit
{
    /** @return Pipeline<Visitor, Greeting, InvalidName|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Visitor::class, 'Visit')
            ->pipe(CheckName::class)
            ->pipe(CountVisit::class);
    }
}
