<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Greeting fewer than once. */
final readonly class TooFew implements DomainError
{
    #[NoThrow]
    public function __construct(public int $times)
    {
    }
}
