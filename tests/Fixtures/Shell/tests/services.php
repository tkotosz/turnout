<?php

declare(strict_types=1);

use Turnout\Tests\Fixtures\Shell\App\Visits;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// Laid over config/services.php (turnout shell --services tests/services.php): no visits yet; no
// runs kept, unless TURNOUT_EXAMPLES names a folder (the viewer's scratchpad names one): every run
// kept there, with its values.

$examples = (string) getenv('TURNOUT_EXAMPLES');

return [
    Traces::class => $examples === ''
        ? null
        : new Traces(dirname(__DIR__) . "/$examples", Keep::Every, values: true, root: dirname(__DIR__)),
    Visits::class => static fn (): Visits => new Visits(),
];
