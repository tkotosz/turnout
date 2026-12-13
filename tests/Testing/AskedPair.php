<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;

/** Two arguments asked for, one after the other. */
final readonly class AskedPair
{
    public function __construct(
        #[Argument('The first')] #[Ask('First?')] public string $first,
        #[Argument('The second')] #[Ask('Second?')] public string $second,
    ) {
    }
}
