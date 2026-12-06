<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\Invalid;

/** Every problem of a sign-up, in one answer. */
final class ReportInvalid
{
    /** @param Invalid<InvalidField> $invalid */
    public function __invoke(Invalid $invalid): Response
    {
        return new Response(422, implode('; ', array_map(
            static fn (InvalidField $e): string => "$e->field: $e->problem",
            $invalid->errors,
        )));
    }
}
