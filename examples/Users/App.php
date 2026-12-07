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
    public static function pipeline(Users $users, Log $log = new Log()): Pipeline
    {
        // every field checked, and every problem reported at once: the fields by name, or an
        // Invalid holding every field's problem by name
        $signUp = Construct::validateAll([
            'name' => Pipeline::for(Request::class)->pipe(new CheckName()),
            'email' => Pipeline::for(Request::class)->pipe(new CheckEmail()),
            'password' => Pipeline::for(Request::class)->pipe(new CheckPassword()),
            'confirm' => Pipeline::for(Request::class)->pipe(new CheckConfirmation()),
            'terms' => Pipeline::for(Request::class)->pipe(new CheckTerms()),
        ]);

        // an error handler that is a pipeline: it starts from the error it takes. Logging can fail:
        // LogConflict returns that as LogUnavailable, and the conflict is answered all the same
        $answerConflict = Pipeline::for(UserAlreadyExists::class, 'Answer a conflict')
            ->tee(new LogConflict($log))
            ->pipe(new Conflict())
            ->pipeError(new AnswerWithoutLog());

        $createUser = Pipeline::for(Request::class, 'Create a user')
            ->pipe(new Route('POST', '/users'))
            ->pipe($signUp)
            ->pipe(#[NoThrow] static function (array $fields): User {
                // checked, not kept: the example keeps users in memory, without passwords
                return new User($fields['name'], $fields['email']);
            }, 'Make the user')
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

        // every row checked, every problem reported at once; then each saved, the first conflict stopping it
        $importUsers = Pipeline::for(Request::class, 'Import users')
            ->pipe(new Route('POST', '/users/import'))
            ->pipe(new ReadRows())
            ->pipe(Construct::validateEach(Pipeline::for(Row::class, 'Check a row')->pipe(new CheckRow())))
            ->pipe(Construct::each(Pipeline::for(User::class, 'Save a user')->pipe(new SaveUser($users))))
            ->pipe(new Imported())
            ->pipeError($answerConflict)
            ->pipeError(new ReportInvalidRows());

        // two lookups on one request, their users by name: the first that fails stops it
        $compareUsers = Pipeline::for(Request::class, 'Compare two users')
            ->pipe(new Route('GET', '/compare/*'))
            ->pipe(Construct::all([
                'first' => Pipeline::for(Request::class)->pipe(new FindCompared($users, 0)),
                'second' => Pipeline::for(Request::class)->pipe(new FindCompared($users, 1)),
            ]))
            ->pipe(new Compare())
            ->pipeError(#[NoThrow] static function (UserNotFound $e): Response {
                return new Response(404, "no user $e->name");
            });

        return Pipeline::for(Request::class, 'Users')
            ->pipe(Construct::choose($createUser, $importUsers, $listUsers, $getUser, $compareUsers))
            // the handlers at the edge throw nothing: no error value, and no exception, leaves the app
            // closures named for people reading the flow (the viewer shows the name; unnamed, their types)
            ->pipeError(#[NoThrow] static function (NoneAccepted $e): Response {
                return new Response(404, 'no such page');
            }, 'No such page')
            ->pipeError(#[NoThrow] static function (BrokenPipe $e): Response {
                return new Response(500, 'something broke');
            }, 'Something broke');
    }
}
