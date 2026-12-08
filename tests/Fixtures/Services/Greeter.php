<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** Built from its constructor: a class it is given, a text left to its default. */
final readonly class Greeter
{
    public function __construct(public Clock $clock, public string $greeting = 'Hello')
    {
    }
}
