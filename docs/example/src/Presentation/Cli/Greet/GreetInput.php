<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\Greet;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** What hello:greet takes from the command line. */
final readonly class GreetInput
{
    public function __construct(
        #[Argument('Who to greet')] public string $name,
        #[Option('How many times')] public int $times = 1,
    ) {
    }
}
