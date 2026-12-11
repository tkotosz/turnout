<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers\Data;

use Turnout\Pipeline\Effect;

/**
 * "Remove these users?" A question the use case asks once it knows who matches. The answer: yes
 * or no.
 *
 * @implements Effect<bool>
 */
final readonly class ConfirmRemoval implements Effect
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}
