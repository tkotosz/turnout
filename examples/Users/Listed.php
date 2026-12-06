<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** The answer to a listing: one line per user. */
final class Listed
{
    /** @param list<string> $lines */
    public function __invoke(array $lines): Response
    {
        return new Response(200, implode("\n", $lines));
    }
}
