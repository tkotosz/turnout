<?php

declare(strict_types=1);

use Turnout\Tests\Fixtures\Shell\App\Visits;

// The project the shell's tests open: the visits counted so far, its development data.

return [
    Visits::class => static fn (): Visits => new Visits(['ada' => 2]),
];
