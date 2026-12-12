<?php

declare(strict_types=1);

namespace Turnout\Http\Auth;

use Random\RandomException;
use RuntimeException;

/** A session's id: 32 random bytes, as 64 hex digits. */
final readonly class SessionId
{
    /** @throws RuntimeException no randomness to make one from */
    public static function make(): string
    {
        try {
            return bin2hex(random_bytes(32));
        } catch (RandomException $e) {
            throw new RuntimeException('No randomness to make a session id from: ' . $e->getMessage(), previous: $e);
        }
    }
}
