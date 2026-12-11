<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Symfony\Component\Console\Attribute\Argument;

/** What users:create takes from the command line. */
final readonly class CreateUserInput
{
    public function __construct(
        #[Argument('The user\'s name')] public string $name,
        #[Argument('Their email address')] public string $email,
    ) {
    }
}
