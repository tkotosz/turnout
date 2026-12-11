<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\Option;

final readonly class AskedOption
{
    public function __construct(#[Option] #[Ask('Which size?')] public string $size = '')
    {
    }
}
