<?php

declare(strict_types=1);

namespace Example\Domain;

use Turnout\Pipeline\DomainError;

/** No note of this number. */
final readonly class NoteNotFound implements DomainError
{
    public function __construct(public int $id)
    {
    }
}
