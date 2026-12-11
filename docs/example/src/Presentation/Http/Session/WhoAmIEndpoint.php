<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /me: who the session is of; no session, 401. */
final readonly class WhoAmIEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Who am I endpoint')
            ->pipe(Route::get('/me'))
            ->pipe(SessionUser::class)
            ->pipe(SayWho::class)
            ->pipeError(Unauthorized::class);
    }
}
