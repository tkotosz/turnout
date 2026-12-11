<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Follow;

use Turnout\Pipeline\Report;

/** A line, written as it comes. */
final readonly class Line implements Report
{
    public function __construct(public string $text)
    {
    }
}
