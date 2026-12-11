<?php

declare(strict_types=1);

namespace Example\Domain;

/** A note, and when it last changed. */
final readonly class Note
{
    public function __construct(public int $id, public string $text, public string $updatedAt)
    {
    }
}
