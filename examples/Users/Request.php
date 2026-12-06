<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** A request, as small as the example needs. */
final readonly class Request
{
    /** @param array<string, string> $body */
    public function __construct(public string $method, public string $path, public array $body = [])
    {
    }
}
