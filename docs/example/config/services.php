<?php

declare(strict_types=1);

use Example\Presentation\Http\Api;
use Turnout\Application;

// What autowiring can't handle: every other class is created from its constructor.
return [
    Application::class => Api::class,
];
