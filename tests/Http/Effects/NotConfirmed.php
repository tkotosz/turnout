<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Effects;

use Turnout\Pipeline\DomainError;

final readonly class NotConfirmed implements DomainError
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}
