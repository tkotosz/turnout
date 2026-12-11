<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Orders;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapList;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /orders/{id}/rows: a JSON list of rows, each read into an OrderRow. */
final readonly class AddRowsEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Add rows endpoint')
            ->pipe(Route::post('/orders/{id:int}/rows'))
            ->pipe(MapList::of(OrderRow::class))
            ->pipe(RespondRowsAdded::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
