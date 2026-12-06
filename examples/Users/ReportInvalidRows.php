<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\Invalid;
use Pipeline\NoThrow;

/** Every problem of an import at once, row by row (counted from 1). */
final class ReportInvalidRows
{
    /** @param Invalid<InvalidField> $invalid */
    #[NoThrow]
    public function __invoke(Invalid $invalid): Response
    {
        $problems = [];
        foreach ($invalid->errors as $row => $error) {
            $problems[] = 'row ' . ($row + 1) . ": $error->field: $error->problem";
        }

        return new Response(422, implode('; ', $problems));
    }
}
