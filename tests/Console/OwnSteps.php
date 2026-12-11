<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

final readonly class OwnSteps
{
    public function __construct(#[Option('Its own')] public bool $steps = false)
    {
    }
}
