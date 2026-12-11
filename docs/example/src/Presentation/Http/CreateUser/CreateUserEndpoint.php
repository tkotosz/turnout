<?php

declare(strict_types=1);

namespace Example\Presentation\Http\CreateUser;

use Example\Application\CreateUser\CreateUser;
use Example\Application\CreateUser\Data\NewUser;
use Example\Presentation\Http\Answer\AnswerNameTaken;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /users: a new user from the body (JSON or a form), 201; its problems by field, 422; a name taken, 409. */
final readonly class CreateUserEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Create a user endpoint')
            ->pipe(Route::post('/users'))
            ->pipe(MapRequest::to(NewUser::class))
            ->pipe(CreateUser::class)
            ->pipe(RespondCreated::class)
            ->pipeError(ReportProblems::class)
            ->pipeError(AnswerNameTaken::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
