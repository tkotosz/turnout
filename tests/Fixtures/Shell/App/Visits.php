<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** The visits counted, by name, in memory. */
final class Visits
{
    /** @param array<string, int> $counts */
    public function __construct(private array $counts = [])
    {
    }

    /** One more visit: how many there were. */
    public function add(string $name): int
    {
        return $this->counts[$name] = ($this->counts[$name] ?? 0) + 1;
    }

    public function forget(string $name): void
    {
        unset($this->counts[$name]);
    }

    public function of(string $name): int
    {
        return $this->counts[$name] ?? 0;
    }
}
