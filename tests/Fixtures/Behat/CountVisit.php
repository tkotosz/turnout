<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

/** The visit counted: which one it is. */
final readonly class CountVisit
{
    public function __construct(private Visits $visits)
    {
    }

    public function __invoke(Visitor $visitor): int
    {
        return $this->visits->count($visitor->name);
    }
}
