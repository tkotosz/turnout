<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers\Data;

/** The users removed, by name. */
final readonly class Removed
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}
