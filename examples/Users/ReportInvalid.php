<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\Invalid;
use Turnout\NoThrow;

/** Every problem of a sign-up, in one answer. */
final class ReportInvalid
{
    /** @param Invalid<InvalidField> $invalid */
    #[NoThrow]
    public function __invoke(Invalid $invalid): Response
    {
        return new Response(422, implode('; ', array_map(
            static fn (InvalidField $e): string => "$e->field: $e->problem",
            $invalid->errors,
        )));
    }
}
