<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;
use Pipeline\NotAccepted;

/** A guard: the request is for this method and path (a path ending in `*` takes the rest). */
final readonly class Route
{
    public function __construct(private string $method, private string $path)
    {
    }

    #[NoThrow]
    public function __invoke(Request $request): Request|NotAccepted
    {
        $matches = str_ends_with($this->path, '*')
            ? str_starts_with($request->path, substr($this->path, 0, -1))
            : $request->path === $this->path;

        return $request->method === $this->method && $matches ? $request : new NotAccepted("not $this->method $this->path");
    }
}
