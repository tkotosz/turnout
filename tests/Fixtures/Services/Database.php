<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Services;

/** Needs a text with no default: built from a definition only. */
final readonly class Database
{
    public function __construct(public string $dsn)
    {
    }
}
