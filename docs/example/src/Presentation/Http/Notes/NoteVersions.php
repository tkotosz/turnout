<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

/** Each note's version (its updated_at): cheap to read, changed whenever the note is. */
final class NoteVersions
{
    /** @var array<int, string> */
    private array $versions = [7 => '2026-12-11 10:00:00'];

    public function of(int $id): ?string
    {
        return $this->versions[$id] ?? null;
    }
}
