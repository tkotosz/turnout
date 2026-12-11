<?php

declare(strict_types=1);

namespace Example\Presentation\Http\GetUser;

use Example\Application\GetUser\Data\UserName;
use Example\Application\GetUser\GetUser;
use Example\Presentation\Http\Answer\AnswerNoSuchUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /users/{name}: the user, 200; no such user, 404. */
final readonly class GetUserEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Get a user endpoint')
            ->pipe(Route::get('/users/{name}'))
            ->pipe(MapRequest::to(UserName::class))
            ->pipe(GetUser::class)
            ->pipe(RespondWithUser::class)
            ->pipeError(AnswerNoSuchUser::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
