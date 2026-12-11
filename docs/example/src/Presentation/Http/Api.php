<?php

declare(strict_types=1);

namespace Example\Presentation\Http;

use Example\Presentation\Http\CreateUser\CreateUserEndpoint;
use Example\Presentation\Http\GetUser\GetUserEndpoint;
use Example\Presentation\Http\Hello\HelloEndpoint;
use Example\Presentation\Http\JoinTeam\JoinTeamEndpoint;
use Example\Presentation\Http\Orders\AddRowsEndpoint;
use Example\Presentation\Http\Orders\ShowOrderEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** The whole application over HTTP: its endpoints (the first whose route takes the request answers it), then what is left, answered. */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Example API')
            ->pipe(Pipeline::choose(
                HelloEndpoint::class,
                GetUserEndpoint::class,
                CreateUserEndpoint::class,
                ShowOrderEndpoint::class,
                AddRowsEndpoint::class,
                JoinTeamEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
