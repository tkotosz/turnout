<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

/** The body: the start of the names, and, once a 428 has shown who matches, the token it gave for them. */
final readonly class RemoveRequest
{
    /** @param non-empty-string $prefix */
    public function __construct(public string $prefix, public ?string $confirm = null)
    {
    }
}
