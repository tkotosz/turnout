<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\BrokenPipe;
use Pipeline\Construct;
use Pipeline\NoneAccepted;
use Pipeline\NoThrow;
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
        )->into(#[NoThrow] static function (string $name, string $email): User {
            return new User($name, $email);
        });

        // an error handler that is a pipeline: it starts from the error it takes. Logging can fail
        // (LogConflict is not marked NoThrow): its exception becomes a BrokenPipe, answered by the app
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
            ->pipeError(#[NoThrow] static function (UserNotFound $e): Response {
                return new Response(404, "no user $e->name");
            });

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
            // the handlers at the edge throw nothing: no error value, and no exception, leaves the app
            ->pipeError(#[NoThrow] static function (NoneAccepted $e): Response {
                return new Response(404, 'no such page');
            })
            ->pipeError(#[NoThrow] static function (BrokenPipe $e): Response {
                return new Response(500, 'something broke');
            });
    }
}
