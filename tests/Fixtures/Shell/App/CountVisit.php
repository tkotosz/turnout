<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use RuntimeException;

/** The visit counted; nobody's cannot be. */
final readonly class CountVisit
{
    public function __construct(private Visits $visits)
    {
    }

    public function __invoke(Visitor $visitor): Greeting
    {
        if ($visitor->name === 'nobody') {
            throw new RuntimeException('the visits are down');
        }

        return new Greeting($visitor->name, $this->visits->add($visitor->name));
    }
}
