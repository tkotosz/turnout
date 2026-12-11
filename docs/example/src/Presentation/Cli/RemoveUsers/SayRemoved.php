<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Example\Application\RemoveUsers\Data\Removed;
use Turnout\Console\Outcome;

/** An [OK] block naming the users removed, exit code 0. */
final readonly class SayRemoved
{
    public function __invoke(Removed $removed): Outcome
    {
        return $removed->names === []
            ? Outcome::success('No user matches: none removed.')
            : Outcome::success('Removed ' . implode(', ', $removed->names) . '.');
    }
}
