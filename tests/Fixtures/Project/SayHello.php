<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /hello/{name}: a greeting, in the words the salutation has. */
final readonly class SayHello
{

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Say hello')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(Greet::class);
    }
}
