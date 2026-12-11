<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\RemoveUsers;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * POST /users/remove `{"prefix": "a"}`: 428 with the users that match and a token for them; the
 * same request with `"confirm": <the token>` removes them, 200. (An application also checks who
 * may.)
 */
final readonly class RemoveUsersEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Remove users endpoint')
            ->pipe(Route::post('/users/remove'))
            ->pipe(MapRequest::to(RemoveRequest::class))
            ->pipe(Pipeline::answering(
                ConfirmFromRequest::class,
                Pipeline::for(RemoveRequest::class, 'Remove what the request confirms')
                    ->pipe(ToPrefix::class)
                    ->pipe(RemoveUsers::class),
            ))
            ->pipe(RespondRemoved::class)
            ->pipeError(AskToConfirm::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
