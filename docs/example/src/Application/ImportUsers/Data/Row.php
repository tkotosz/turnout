<?php

declare(strict_types=1);

namespace Example\Application\ImportUsers\Data;

/** A user to import: a name and an email address. */
final readonly class Row
{
    /**
     * @param non-empty-string $name
     * @param non-empty-string $email
     */
    public function __construct(public string $name, public string $email)
    {
    }
}
