<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ImportUsers;

use Example\Application\ImportUsers\Data\Row;
use Example\Application\ImportUsers\ImportUsers;
use Example\Presentation\Http\Answer\AnswerNameTaken;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapList;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /users/import: a JSON list of users, 201; a row that is not one, 422 by row; a name taken, 409. */
final readonly class ImportUsersEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Import users endpoint')
            ->pipe(Route::post('/users/import'))
            ->pipe(MapList::of(Row::class))
            ->pipe(ToImport::class)
            ->pipe(ImportUsers::class)
            ->pipe(RespondImported::class)
            ->pipeError(AnswerNameTaken::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
