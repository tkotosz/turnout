<?php

declare(strict_types=1);

namespace Example\Domain;

/** A user of the API. */
final readonly class User
{
    public function __construct(public string $name, public string $email)
    {
    }
}
