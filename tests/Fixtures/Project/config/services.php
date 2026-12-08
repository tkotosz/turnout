<?php

declare(strict_types=1);

use Turnout\Application;
use Turnout\Tests\Fixtures\Project\Api;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// The project the kernel's and the command's tests boot: its application; every run kept in the
// folder TURNOUT_TRACES names, when it names one.

$traces = getenv('TURNOUT_TRACES');

return [
    Application::class => Api::class,
    ...(is_string($traces) && $traces !== '' ? [Traces::class => static fn (): Traces => new Traces($traces, Keep::Every)] : []),
];
