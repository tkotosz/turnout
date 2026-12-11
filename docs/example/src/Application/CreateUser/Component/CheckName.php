<?php

declare(strict_types=1);

namespace Example\Application\CreateUser\Component;

use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;

/** The name: at least 2 characters. */
final readonly class CheckName
{
    public function __invoke(NewUser $new): string|Problem
    {
        return strlen($new->name) >= 2 ? $new->name : new Problem('at least 2 characters');
    }
}
