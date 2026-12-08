<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** The other half of a cycle. */
final readonly class Egg
{
    public function __construct(public Chicken $chicken)
    {
    }
}
