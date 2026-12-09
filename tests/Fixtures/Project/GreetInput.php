<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** `hello:greet [name] [--times N] [--loud]`, as an object. */
final readonly class GreetInput
{
    public function __construct(
        #[Argument('Who to greet')] public string $name = 'world',
        #[Option('How many times')] public int $times = 1,
        #[Option('In capitals', shortcut: 'l')] public bool $loud = false,
    ) {
    }
}
