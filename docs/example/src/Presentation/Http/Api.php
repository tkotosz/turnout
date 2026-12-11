<?php

declare(strict_types=1);

namespace Example\Presentation\Http;

use Example\Presentation\Http\AddRows\AddRowsEndpoint;
use Example\Presentation\Http\Auth\MyOrderEndpoint;
use Example\Presentation\Http\CreateUser\CreateUserEndpoint;
use Example\Presentation\Http\GetUser\GetUserEndpoint;
use Example\Presentation\Http\Hello\HelloEndpoint;
use Example\Presentation\Http\ImportUsers\ImportUsersEndpoint;
use Example\Presentation\Http\JoinTeam\JoinTeamEndpoint;
use Example\Presentation\Http\ListUsers\ListUsersEndpoint;
use Example\Presentation\Http\Notes\NoteEndpoint;
use Example\Presentation\Http\Orders\GetOrderEndpoint;
use Example\Presentation\Http\RemoveUsers\RemoveUsersEndpoint;
use Example\Presentation\Http\Session\SignInEndpoint;
use Example\Presentation\Http\Session\SignOutEndpoint;
use Example\Presentation\Http\Session\WhoAmIEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Auth\SameOrigin;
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
            ->pipe(SameOrigin::class)
            ->pipe(Pipeline::choose(
                HelloEndpoint::class,
                ListUsersEndpoint::class,
                GetUserEndpoint::class,
                CreateUserEndpoint::class,
                ImportUsersEndpoint::class,
                RemoveUsersEndpoint::class,
                GetOrderEndpoint::class,
                MyOrderEndpoint::class,
                AddRowsEndpoint::class,
                JoinTeamEndpoint::class,
                SignInEndpoint::class,
                WhoAmIEndpoint::class,
                SignOutEndpoint::class,
                NoteEndpoint::class,
            ))
            ->pipeError(Forbidden::class)
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
