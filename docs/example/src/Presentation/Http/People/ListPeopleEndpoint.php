<?php

declare(strict_types=1);

namespace Example\Presentation\Http\People;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Negotiation\Negotiate;
use Turnout\Http\Negotiation\NotAcceptable;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /people: the people, as JSON or CSV, as the client accepts; neither, 406. */
final readonly class ListPeopleEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'List people endpoint')
            ->pipe(Route::get('/people'))
            ->pipe(Negotiate::from(['application/json', 'text/csv']))
            ->pipe(RespondWithPeople::class)
            ->pipeError(NotAcceptable::class);
    }
}
