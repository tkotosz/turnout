<?php

declare(strict_types=1);

namespace Example\Domain;

/** Where notes are kept. */
interface Notes
{
    public function find(int $id): Note|NoteNotFound;

    /** What changes whenever the note does (its updated_at): cheap to read; null when there is no such note. */
    public function versionOf(int $id): ?string;
}
