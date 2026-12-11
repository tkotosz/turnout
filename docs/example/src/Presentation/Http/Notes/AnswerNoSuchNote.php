<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Example\Domain\NoteNotFound;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 404: the note a route names is not kept. */
final readonly class AnswerNoSuchNote
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(NoteNotFound $e): ResponseInterface
    {
        return $this->respond->problem(404, 'No such note', "There is no note $e->id.");
    }
}
