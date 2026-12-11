<?php

declare(strict_types=1);

namespace Example\Domain;

/** The API tokens given out, and whose each is. */
interface ApiTokens
{
    /** The name of the user the token is of; null when it is none of them. */
    public function userOf(string $token): ?string;
}
