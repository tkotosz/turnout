<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;

/** An input class with an argument Symfony's application has: command. */
final readonly class TakenArgument
{
    public function __construct(#[Argument('What to run')] public string $command)
    {
    }
}
