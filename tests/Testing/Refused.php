<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use Turnout\Pipeline\DomainError;

/** A domain error a stand-in gives. */
final readonly class Refused implements DomainError
{
}
