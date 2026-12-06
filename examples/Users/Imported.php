<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** The answer to an import. */
final class Imported
{
    /** @param list<User> $users */
    #[NoThrow]
    public function __invoke(array $users): Response
    {
        return new Response(201, 'imported ' . count($users) . ' users');
    }
}
