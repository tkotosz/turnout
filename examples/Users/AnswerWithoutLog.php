<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** The conflict could not be logged: it is answered all the same. */
final readonly class AnswerWithoutLog
{
    #[NoThrow]
    public function __invoke(LogUnavailable $e): Response
    {
        return new Conflict()($e->conflict);
    }
}
