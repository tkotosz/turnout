<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/**
 * Logs a sign-up with an email already taken: a dead end, the error goes on unchanged. Writing a
 * log can fail: that is returned as LogUnavailable, not thrown, so it is in the types and handled.
 */
final readonly class LogConflict
{
    public function __construct(private Log $log)
    {
    }

    #[NoThrow]
    public function __invoke(UserAlreadyExists $e): ?LogUnavailable
    {
        try {
            $this->log->write("sign-up with $e->email, already taken");
        } catch (\Throwable $failure) {
            return new LogUnavailable($e, $failure->getMessage());
        }

        return null;
    }
}
