<?php

declare(strict_types=1);

namespace Example\Infrastructure;

use Example\Domain\Note;
use Example\Domain\NoteNotFound;
use Example\Domain\Notes;

/** Notes kept in memory, those given to begin with. */
final readonly class InMemoryNotes implements Notes
{
    /** @param list<Note> $notes */
    public function __construct(private array $notes = [])
    {
    }

    public function find(int $id): Note|NoteNotFound
    {
        foreach ($this->notes as $note) {
            if ($note->id === $id) {
                return $note;
            }
        }

        return new NoteNotFound($id);
    }

    public function versionOf(int $id): ?string
    {
        $note = $this->find($id);

        return $note instanceof Note ? $note->updatedAt : null;
    }
}
