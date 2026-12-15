<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

/** An input class with the negation of an option Symfony's application has: --no-ansi. */
final readonly class TakenNegation
{
    public function __construct(#[Option('Plain')] public bool $noAnsi = false)
    {
    }
}
