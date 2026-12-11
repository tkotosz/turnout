<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\AnswerUnchanged;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /notes/{id}: a note; 304 before the work when the client has its version. */
final readonly class NoteEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Note endpoint')
            ->pipe(Route::get('/notes/{id:int}'))
            ->pipe(UnlessUnchanged::class)
            ->pipe(RespondWithNote::class)
            ->pipeError(AnswerUnchanged::class);
    }
}
