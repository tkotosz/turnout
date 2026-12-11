<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

/**
 * The token a 428 gives for the users it shows, and the client sends back: the same names give the
 * same token, in any order; any other set, another one. Short, however many users match.
 */
final readonly class ConfirmationToken
{
    /** @param list<string> $names */
    public static function of(array $names): string
    {
        sort($names);

        return hash('sha256', json_encode($names, JSON_THROW_ON_ERROR));
    }
}
