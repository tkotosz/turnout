<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Stringable;

/** A choice given as an object that is text. */
final readonly class Label implements Stringable
{
    public function __construct(private string $text)
    {
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
