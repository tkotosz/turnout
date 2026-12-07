<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\NoThrow;

/** The conflict could not be logged: it is answered all the same. */
final readonly class AnswerWithoutLog
{
    #[NoThrow]
    public function __invoke(LogUnavailable $e): Response
    {
        return new Conflict()($e->conflict);
    }
}
