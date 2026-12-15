<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

/** An input class with an option Symfony's application has: --quiet. */
final readonly class TakenOption
{
    public function __construct(#[Option('Less')] public bool $quiet = false)
    {
    }
}
