<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

final readonly class OptionWithoutDefault
{
    public function __construct(#[Option] public string $size)
    {
    }
}
