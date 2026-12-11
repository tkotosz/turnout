<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;

final readonly class ListWithDefault
{
    /** @param list<string> $words */
    public function __construct(#[Argument] #[Ask('Words?', default: 'hi')] public array $words = [])
    {
    }
}
