<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;

/** A marked parameter that is not promoted: there is no property to read it into. Refused. */
final readonly class NotPromoted
{
    public string $name;

    public function __construct(#[Argument] string $name)
    {
        $this->name = $name;
    }
}
