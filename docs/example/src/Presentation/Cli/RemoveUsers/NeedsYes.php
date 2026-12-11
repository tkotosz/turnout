<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Example\Application\RemoveUsers\Error\NotConfirmed;
use Turnout\Console\Outcome;

/** Not confirmed (no, or nobody at the terminal): a usage error naming --yes, exit code 2. */
final readonly class NeedsYes
{
    public function __invoke(NotConfirmed $e): Outcome
    {
        return Outcome::invalid([
            'confirm' => sprintf('%d users match, none removed: answer yes, or pass --yes', count($e->names)),
        ]);
    }
}
