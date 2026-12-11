<?php

declare(strict_types=1);

namespace Example\Application\GetUser\Data;

/** The name of the user asked for. */
final readonly class UserName
{
    /** @param non-empty-string $name */
    public function __construct(public string $name)
    {
    }
}
