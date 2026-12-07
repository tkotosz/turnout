<?php

declare(strict_types=1);

namespace Turnout\Examples\Users;

use Turnout\Invalid;
use Turnout\NoThrow;

/** Every problem of a sign-up, in one answer. */
final class ReportInvalid
{
    /** @param Invalid<Problem> $invalid every problem by the field's name */
    #[NoThrow]
    public function __invoke(Invalid $invalid): Response
    {
        $problems = [];
        foreach ($invalid->errors as $field => $problem) {
            $problems[] = "$field: $problem->what";
        }

        return new Response(422, implode('; ', $problems));
    }
}
