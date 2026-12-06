<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** A request, as small as the example needs. */
final readonly class Request
{
    /**
     * @param array<string, string> $body
     * @param list<array<string, string>> $rows a list of records sent at once (an import)
     */
    #[NoThrow]
    public function __construct(public string $method, public string $path, public array $body = [], public array $rows = [])
    {
    }
}
