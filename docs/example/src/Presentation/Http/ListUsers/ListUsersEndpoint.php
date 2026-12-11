<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ListUsers;

use Example\Application\ListUsers\ListUsers;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Negotiation\Negotiate;
use Turnout\Http\Negotiation\Negotiated;
use Turnout\Http\Negotiation\NotAcceptable;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /users: every user, as JSON or CSV, as the client accepts; neither, 406. */
final readonly class ListUsersEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'List users endpoint')
            ->pipe(Route::get('/users'))
            ->pipe(Negotiate::from(['application/json', 'text/csv']))
            ->pipe(Pipeline::all([
                'type' => Pipeline::for(Negotiated::class)->pipe(ReadMediaType::class),
                'users' => Pipeline::for(Negotiated::class)->pipe(ToAllUsers::class)->pipe(ListUsers::class),
            ]))
            ->pipe(RespondWithUsers::class)
            ->pipeError(NotAcceptable::class);
    }
}
