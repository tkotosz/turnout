<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** What users:remove takes from the command line. */
final readonly class RemoveUsersInput
{
    /** @param non-empty-string $prefix */
    public function __construct(
        #[Argument('The start of the names of the users to remove')] public string $prefix,
        #[Option('Remove them without asking', shortcut: 'y')] public bool $yes = false,
    ) {
    }
}
