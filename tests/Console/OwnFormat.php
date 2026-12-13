<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Option;

/** An input with an option every command has already. */
final readonly class OwnFormat
{
    public function __construct(#[Option('Its own format')] public string $format = 'xml')
    {
    }
}
