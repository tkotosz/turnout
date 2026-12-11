<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ListUsers;

use Turnout\Http\Negotiation\Negotiated;

/** The media type chosen for the answer. */
final readonly class ReadMediaType
{
    /** @param Negotiated<mixed> $request */
    public function __invoke(Negotiated $request): string
    {
        return $request->type;
    }
}
