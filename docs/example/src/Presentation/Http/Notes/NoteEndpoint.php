<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Example\Application\GetNote\Data\NoteId;
use Example\Application\GetNote\GetNote;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\AnswerUnchanged;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /notes/{id}: a note, 200; 304 before the work when the client has its version; none, 404. */
final readonly class NoteEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Note endpoint')
            ->pipe(Route::get('/notes/{id:int}'))
            ->pipe(UnlessUnchanged::class)
            ->pipe(MapRequest::to(NoteId::class))
            ->pipe(GetNote::class)
            ->pipe(RespondWithNote::class)
            ->pipeError(AnswerUnchanged::class)
            ->pipeError(AnswerNoSuchNote::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
