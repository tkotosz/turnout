<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** The answer to an email already taken. */
final class Conflict
{
    #[NoThrow]
    public function __invoke(UserAlreadyExists $e): Response
    {
        return new Response(409, "$e->email is taken");
    }
}
