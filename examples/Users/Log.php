<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** Where the app writes what happened: in memory, for the example; it can be down, as a real one can. */
final class Log
{
    /** @var list<string> */
    public array $lines = [];

    public function __construct(private bool $working = true)
    {
    }

    public function write(string $line): void
    {
        if (!$this->working) {
            throw new \RuntimeException('the log is unavailable');
        }
        $this->lines[] = $line;
    }
}
