<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers\Error;

use Turnout\Pipeline\DomainError;

/** The removal was not confirmed (answered no, or nobody answered): nothing removed. */
final readonly class NotConfirmed implements DomainError
{
    /** @param list<string> $names the users that match, to confirm */
    public function __construct(public array $names)
    {
    }
}
