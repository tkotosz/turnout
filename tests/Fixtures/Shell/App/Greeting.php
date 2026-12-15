<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

/** What a visitor is greeted with: how many visits they made. */
final readonly class Greeting
{
    public function __construct(public string $name, public int $visits)
    {
    }
}
