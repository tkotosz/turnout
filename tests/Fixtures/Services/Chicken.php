<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** One half of a cycle. */
final readonly class Chicken
{
    public function __construct(public Egg $egg)
    {
    }
}
