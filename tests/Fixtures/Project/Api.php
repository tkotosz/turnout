<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Project;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** The project's application: one route, the request no route takes, and what broke. */
final readonly class Api implements Application
{
    public function __construct(private SayHello $sayHello)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Hello API')
            ->pipe(Pipeline::choose(
                $this->sayHello->pipeline(),
            ))
            ->pipeError(new NoSuchRoute())
            ->pipeError(new ServerError());
    }
}
