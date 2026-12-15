<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

/** The visits counted, by name, in memory. */
final class Visits
{
    /** @var array<string, int> */
    private array $counted = [];

    public function count(string $name): int
    {
        return $this->counted[$name] = ($this->counted[$name] ?? 0) + 1;
    }

    public function of(string $name): int
    {
        return $this->counted[$name] ?? 0;
    }
}
