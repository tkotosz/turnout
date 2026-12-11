<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Symfony\Component\Console\Attribute\Argument;

/** What users:remove takes from the command line. */
final readonly class RemoveUsersInput
{
    /** @param non-empty-string $prefix */
    public function __construct(#[Argument('The start of the names of the users to remove')] public string $prefix)
    {
    }
}
