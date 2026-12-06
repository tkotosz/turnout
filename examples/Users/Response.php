<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** A response. */
final readonly class Response
{
    public function __construct(public int $status, public string $body)
    {
    }
}
