<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Example\Domain\Note;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 200: the note, its ETag made of its version, as UnlessUnchanged checks it. */
final readonly class RespondWithNote
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Note $note): ResponseInterface
    {
        $answer = $this->respond->json(200, ['id' => $note->id, 'text' => $note->text]);

        return $this->respond->cached($answer, version: $note->updatedAt);
    }
}
