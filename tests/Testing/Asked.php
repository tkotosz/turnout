<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;

/** An argument asked for when it is not typed. */
final readonly class Asked
{
    public function __construct(#[Argument('Who')] #[Ask('Who?')] public string $name)
    {
    }
}
