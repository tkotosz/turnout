<?php

declare(strict_types=1);

namespace Example\Application\SignIn\Data;

/** A sign-in as given. */
final readonly class NameAndPassword
{
    public function __construct(public string $name = '', public string $password = '')
    {
    }
}
