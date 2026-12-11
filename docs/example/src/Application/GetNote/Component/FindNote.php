<?php

declare(strict_types=1);

namespace Example\Application\GetNote\Component;

use Example\Application\GetNote\Data\NoteId;
use Example\Domain\Note;
use Example\Domain\NoteNotFound;
use Example\Domain\Notes;

/** The note of that number, or not found. */
final readonly class FindNote
{
    public function __construct(private Notes $notes)
    {
    }

    public function __invoke(NoteId $wanted): Note|NoteNotFound
    {
        return $this->notes->find($wanted->id);
    }
}
