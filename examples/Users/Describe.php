<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** One line about a user. */
final class Describe
{
    #[NoThrow]
    public function __invoke(User $user): string
    {
        return "$user->name <$user->email>";
    }
}
