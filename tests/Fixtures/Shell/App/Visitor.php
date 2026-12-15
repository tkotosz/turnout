<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** Someone visiting, by the name they give. */
final readonly class Visitor
{
    public function __construct(public string $name)
    {
    }
}
