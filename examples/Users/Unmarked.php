<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\BrokenPipe;
use Pipeline\Pipeline;

/**
 * Finding a user, its handlers not marked NoThrow: no error value leaves it,
 * but an exception may (a handler's exception leaves the run). The viewer says so.
 */
final class Unmarked
{
    /** @return Pipeline<Request, Response, never> */
    public static function pipeline(Users $users): Pipeline
    {
        return Pipeline::for(Request::class, 'Get a user, unmarked handlers')
            ->pipe(new FindUser($users))
            ->pipe(new Found())
            ->pipeError(static fn (UserNotFound $e): Response => new Response(404, "no user $e->name"))
            ->pipeError(static fn (BrokenPipe $e): Response => new Response(500, 'something broke'));
    }
}
