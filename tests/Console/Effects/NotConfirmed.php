<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Turnout\Pipeline\DomainError;

final readonly class NotConfirmed implements DomainError
{
}
