<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Turnout\Pipeline\Effect;

/** @implements Effect<bool> */
final readonly class ConfirmDeletion implements Effect
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}
