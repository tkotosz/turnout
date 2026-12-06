<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** The answer to a listing: one line per user. */
final class Listed
{
    /** @param list<string> $lines */
    #[NoThrow]
    public function __invoke(array $lines): Response
    {
        return new Response(200, implode("\n", $lines));
    }
}
