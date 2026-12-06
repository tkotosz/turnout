<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** A response. */
final readonly class Response
{
    #[NoThrow]
    public function __construct(public int $status, public string $body)
    {
    }
}
