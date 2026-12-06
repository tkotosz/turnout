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
        // every field checked, and every problem reported at once
        $signUp = Construct::validateAll(
            Pipeline::for(Request::class, 'name')->pipe(new CheckName()),
            Pipeline::for(Request::class, 'email')->pipe(new CheckEmail()),
        )->into(static fn (string $name, string $email): User => new User($name, $email));

        // an error handler that is a pipeline: it starts from the error it takes
        $answerConflict = Pipeline::for(UserAlreadyExists::class, 'Answer a conflict')
            ->tee(new LogConflict())
            ->pipe(new Conflict());

        $createUser = Pipeline::for(Request::class, 'Create a user')
            ->pipe(new Route('POST', '/users'))
            ->pipe($signUp)
            ->pipe(new SaveUser($users))
            ->pipe(new Created())
            ->pipeError($answerConflict)
            ->pipeError(new ReportInvalid());

        $getUser = Pipeline::for(Request::class, 'Get a user')
            ->pipe(new Route('GET', '/users/*'))
            ->pipe(new FindUser($users))
            ->pipe(new Found())
            ->pipeError(static fn (UserNotFound $e): Response => new Response(404, "no user $e->name"));

        $describeAll = Pipeline::for(Request::class, 'Describe every user')
            ->pipe(new ListUsers($users))
            ->pipe(Construct::each(Pipeline::for(User::class, 'Describe a user')->pipe(new Describe())));

        $listUsers = Pipeline::for(Request::class, 'List users')
            ->pipe(new Route('GET', '/users'))
            ->pipe($describeAll)
            ->tee(new Audit())
            ->pipe(new Listed());

        return Pipeline::for(Request::class, 'Users')
            ->pipe(Construct::choose($createUser, $listUsers, $getUser))
            ->pipeError(static fn (NoneAccepted $e): Response => new Response(404, 'no such page'))
            ->pipeError(static fn (BrokenPipe $e): Response => new Response(500, 'something broke'));
    }
}
