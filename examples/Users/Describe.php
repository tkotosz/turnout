<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** One line about a user. */
final class Describe
{
    public function __invoke(User $user): string
    {
        return "$user->name <$user->email>";
    }
}
