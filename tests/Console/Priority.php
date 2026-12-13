<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

/** Tags may be cases of an int-backed enum too. */
enum Priority: int
{
    case High = 3;
}
