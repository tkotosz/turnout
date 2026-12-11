<?php

declare(strict_types=1);

namespace Example\Presentation\Http\AddRows;

use Example\Application\AddRows\AddRows;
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

/** POST /orders/{id}/rows: a JSON list of rows added to the order, 201; a row that is not one, 422 by row; no such order, 404. */
final readonly class AddRowsEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Add rows endpoint')
            ->pipe(Route::post('/orders/{id:int}/rows'))
            ->pipe(MapRequest::to(RowsSent::class))
            ->pipe(ToNewRows::class)
            ->pipe(AddRows::class)
            ->pipe(RespondRowsAdded::class)
            ->pipeError(AnswerNoSuchOrder::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
