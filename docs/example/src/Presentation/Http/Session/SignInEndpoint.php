<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Example\Application\SignIn\Data\NameAndPassword;
use Example\Application\SignIn\SignIn;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /session: a name and a password, a session started, 204; wrong, 401. */
final readonly class SignInEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Sign in endpoint')
            ->pipe(Route::post('/session'))
            ->pipe(MapRequest::to(NameAndPassword::class))
            ->pipe(SignIn::class)
            ->pipe(StartSession::class)
            ->pipeError(AnswerWrongCredentials::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
