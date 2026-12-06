<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** A record of an import made a user, or its first problem. */
final class CheckRow
{
    #[NoThrow]
    public function __invoke(Row $row): User|InvalidField
    {
        return match (true) {
            strlen($row->name) < 2 => new InvalidField('name', 'at least 2 characters'),
            !str_contains($row->email, '@') => new InvalidField('email', 'an email address, with an @'),
            default => new User($row->name, $row->email),
        };
    }
}
