<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\BrokenPipe;
use Pipeline\Construct;
use Pipeline\NoneAccepted;
use Pipeline\Pipeline;

/** The application: two routes, and every error answered. */
final class App
{
    /** @return Pipeline<Request, Response, never> */
    public static function pipeline(Users $users): Pipeline
    {
        $createUser = Pipeline::for(Request::class, 'Create a user')
            ->pipe(new Route('POST', '/users'))
            ->pipe(new ParseUser())
            ->pipe(new SaveUser($users))
            ->pipe(new Created())
            ->pipeError(static fn (UserAlreadyExists $e): Response => new Response(409, "$e->email is taken"))
            ->pipeError(static fn (InvalidRequest $e): Response => new Response(400, $e->why));

        $getUser = Pipeline::for(Request::class, 'Get a user')
            ->pipe(new Route('GET', '/users/*'))
            ->pipe(new FindUser($users))
            ->pipe(new Found())
            ->pipeError(static fn (UserNotFound $e): Response => new Response(404, "no user $e->name"));

        return Pipeline::for(Request::class, 'Users')
            ->pipe(Construct::choose($createUser, $getUser))
            ->pipeError(static fn (NoneAccepted $e): Response => new Response(404, 'no such page'))
            ->pipeError(static fn (BrokenPipe $e): Response => new Response(500, 'something broke'));
    }
}
