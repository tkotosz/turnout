<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\Greet;

use Turnout\Pipeline\DomainError;

/** Fewer than one greeting asked for. */
final readonly class TooFew implements DomainError
{
    public function __construct(public int $times)
    {
    }
}
