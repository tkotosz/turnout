<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** 200: the note (the expensive work), its ETag made of the same version. */
final readonly class RespondWithNote
{
    public function __construct(private Respond $respond, private NoteVersions $versions)
    {
    }

    /** @param Matched<array{id: int}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        $id = $matched->params['id'];

        $note = $this->respond->json(200, ['id' => $id]);

        return $this->respond->cached($note, version: $this->versions->of($id) ?? '');
    }
}
