<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Turnout\Pipeline\Effect;

/** @implements Effect<bool> */
final readonly class Sure implements Effect
{
}
