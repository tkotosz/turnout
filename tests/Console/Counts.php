<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;

/**
 * A number and a list of numbers: a problem is told by the argument's name (`first-count`, not the
 * parameter's), one in the list by its place.
 */
final readonly class Counts
{
    /** @param list<int> $counts */
    public function __construct(#[Argument] public int $firstCount, #[Argument] public array $counts)
    {
    }
}
