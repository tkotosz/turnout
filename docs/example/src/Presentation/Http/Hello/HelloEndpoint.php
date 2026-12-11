<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Hello;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /hello/{name}: a greeting. */
final readonly class HelloEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Hello endpoint')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(SayHello::class);
    }
}
