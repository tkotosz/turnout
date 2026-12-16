<?php

declare(strict_types=1);

use Turnout\Tests\Fixtures\Shell\App\Visits;
use Turnout\Trace\Traces;

// Laid over config/services.php (turnout shell --services tests/services.php): no visits yet, no
// runs kept.

return [
    Traces::class => null,
    Visits::class => static fn (): Visits => new Visits(),
];
