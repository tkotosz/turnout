<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers;

use Example\Application\RemoveUsers\Component\RemoveMatching;
use Example\Application\RemoveUsers\Data\Prefix;
use Example\Application\RemoveUsers\Data\Removed;
use Example\Application\RemoveUsers\Error\NotConfirmed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Users removed in bulk, by the start of their name, once removing them is confirmed. Who answers is not its business. */
final readonly class RemoveUsers
{
    /** @return Pipeline<Prefix, Removed, NotConfirmed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Prefix::class, 'Remove users')
            ->pipe(RemoveMatching::class);
    }
}
