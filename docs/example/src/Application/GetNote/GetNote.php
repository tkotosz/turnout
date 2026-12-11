<?php

declare(strict_types=1);

namespace Example\Application\GetNote;

use Example\Application\GetNote\Component\FindNote;
use Example\Application\GetNote\Data\NoteId;
use Example\Domain\Note;
use Example\Domain\NoteNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A note, by its number. */
final readonly class GetNote
{
    /** @return Pipeline<NoteId, Note, NoteNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoteId::class, 'Get a note')
            ->pipe(FindNote::class);
    }
}
