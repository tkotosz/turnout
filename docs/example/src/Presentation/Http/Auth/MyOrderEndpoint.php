<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /orders/{id}: an order of the member the token is of; no token, 401; not theirs, 403. */
final readonly class MyOrderEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'My order endpoint')
            ->pipe(Route::get('/orders/{id:int}'))
            ->pipe(MemberByToken::class)
            ->pipe(OwnOrder::class)
            ->pipe(RespondWithOrder::class)
            ->pipeError(Unauthorized::class)
            ->pipeError(Forbidden::class);
    }
}
