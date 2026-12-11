<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;

final readonly class FlagArgument
{
    public function __construct(#[Argument] public bool $quick)
    {
    }
}
