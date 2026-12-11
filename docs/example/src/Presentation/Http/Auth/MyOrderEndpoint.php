<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Example\Application\GetMyOrder\GetMyOrder;
use Example\Presentation\Http\Answer\AnswerNoSuchOrder;
use Example\Presentation\Http\Orders\RespondWithOrder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /orders/{id}: the order of the user the token is of, 200; no token or a wrong one, 401; someone else's, 403; none, 404. */
final readonly class MyOrderEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'My order endpoint')
            ->pipe(Route::get('/orders/{id:int}'))
            ->pipe(TokenUser::class)
            ->pipe(ToMyOrder::class)
            ->pipe(GetMyOrder::class)
            ->pipe(RespondWithOrder::class)
            ->pipeError(AnswerNotYours::class)
            ->pipeError(AnswerNoSuchOrder::class)
            ->pipeError(Unauthorized::class);
    }
}
