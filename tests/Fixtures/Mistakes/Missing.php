<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Mistakes;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

final readonly class Missing implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
