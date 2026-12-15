<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use Turnout\Pipeline\DomainError;

/** A name that is not letters only. */
final readonly class InvalidName implements DomainError
{
    public function __construct(public string $name, public string $why = 'letters only')
    {
    }
}
