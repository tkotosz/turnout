<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ListUsers;

use Example\Application\ListUsers\Data\AllUsers;
use Turnout\Http\Negotiation\Negotiated;

/** The use case's command: the request asks for every user. */
final readonly class ToAllUsers
{
    /** @param Negotiated<mixed> $request */
    public function __invoke(Negotiated $request): AllUsers
    {
        return new AllUsers();
    }
}
