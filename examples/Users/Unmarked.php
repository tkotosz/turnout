<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\BrokenPipe;
use Pipeline\Pipeline;

/**
 * Finding a user, its handlers not marked NoThrow: each may throw, and its exception becomes a
 * BrokenPipe like a step's; the one from the last handler is left at the edge, with nothing after
 * it to take it. The types and the viewer say so.
 */
final class Unmarked
{
    /** @return Pipeline<Request, Response, BrokenPipe> the last handler's own exception may still give one */
    public static function pipeline(Users $users): Pipeline
    {
        return Pipeline::for(Request::class, 'Get a user, unmarked handlers')
            ->pipe(new FindUser($users))
            ->pipe(new Found())
            ->pipeError(static fn (UserNotFound $e): Response => new Response(404, "no user $e->name"))
            ->pipeError(static fn (BrokenPipe $e): Response => new Response(500, 'something broke'));
    }
}
