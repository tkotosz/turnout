<?php

declare(strict_types=1);

namespace Example\Application\GetNote\Data;

/** The number of the note asked for. */
final readonly class NoteId
{
    public function __construct(public int $id)
    {
    }
}
