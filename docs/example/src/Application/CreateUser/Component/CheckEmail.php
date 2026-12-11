<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Component;

use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;

/** The email address: with an @, at least. */
final readonly class CheckEmail
{
    public function __invoke(NewUser $new): string|Problem
    {
        return str_contains($new->email, '@') ? $new->email : new Problem('an email address, with an @');
    }
}
