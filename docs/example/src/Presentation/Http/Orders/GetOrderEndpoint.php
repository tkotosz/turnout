<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Example\Application\GetOrder\Data\OrderOfUser;
use Example\Application\GetOrder\GetOrder;
use Example\Presentation\Http\Answer\AnswerNoSuchOrder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /users/{name}/orders/{id}: an order of a user, 200; none, 404. */
final readonly class GetOrderEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Get an order endpoint')
            ->pipe(Route::get('/users/{name}/orders/{id:int}'))
            ->pipe(MapRequest::to(OrderOfUser::class))
            ->pipe(GetOrder::class)
            ->pipe(RespondWithOrder::class)
            ->pipeError(AnswerNoSuchOrder::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
