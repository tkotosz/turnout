<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Example\Domain\User;
use Turnout\Console\Outcome;

/** An [OK] block naming the user made, exit code 0. */
final readonly class SayCreated
{
    public function __invoke(User $user): Outcome
    {
        return Outcome::success("Created $user->name ($user->email).");
    }
}
