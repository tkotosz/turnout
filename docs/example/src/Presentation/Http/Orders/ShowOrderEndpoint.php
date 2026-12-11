<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /users/{name}/orders/{id}: an order of a user, by its number. */
final readonly class ShowOrderEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Show an order endpoint')
            ->pipe(Route::get('/users/{name}/orders/{id:int}'))
            ->pipe(ShowOrder::class);
    }
}
