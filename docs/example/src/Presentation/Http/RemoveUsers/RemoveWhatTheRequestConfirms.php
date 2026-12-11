<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\Data\Removed;
use Example\Application\RemoveUsers\Error\NotConfirmed;
use Example\Application\RemoveUsers\RemoveUsers;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The part of the endpoint whose question is answered from the request: the request made the use
 * case's command, and the use case run. The endpoint runs it inside `Pipeline::answering()`, so
 * the confirmation the request sent back answers the question the use case asks.
 */
final readonly class RemoveWhatTheRequestConfirms
{
    /** @return Pipeline<RemoveRequest, Removed, NotConfirmed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RemoveRequest::class, 'Remove what the request confirms')
            ->pipe(ToPrefix::class)
            ->pipe(RemoveUsers::class);
    }
}
