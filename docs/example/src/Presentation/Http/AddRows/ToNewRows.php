<?php

declare(strict_types=1);

namespace Example\Presentation\Http\AddRows;

use Example\Application\AddRows\Data\NewRows;

/** What the request sent, as the use case's command. */
final readonly class ToNewRows
{
    public function __invoke(RowsSent $sent): NewRows
    {
        return new NewRows($sent->id, $sent->rows);
    }
}
