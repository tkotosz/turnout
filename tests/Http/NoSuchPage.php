<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Turnout\Pipeline\DomainError;

final readonly class NoSuchPage implements DomainError
{
}
