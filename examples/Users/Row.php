<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

/** One record of an import, as sent. */
final readonly class Row
{
    #[NoThrow]
    public function __construct(public string $name, public string $email)
    {
    }
}
