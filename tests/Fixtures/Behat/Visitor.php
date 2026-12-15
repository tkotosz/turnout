<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

/** Who visits. */
final readonly class Visitor
{
    public function __construct(public string $name)
    {
    }
}
