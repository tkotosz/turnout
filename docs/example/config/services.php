<?php

declare(strict_types=1);

use Example\Domain\Users;
use Example\Infrastructure\InMemoryUsers;
use Example\Presentation\Http\Api;
use Turnout\Application;

// What autowiring can't handle: every other class is created from its constructor.
return [
    // the application the kernel runs
    Application::class => Api::class,

    // where users are kept: in memory here; an application keeps them in a database
    Users::class => InMemoryUsers::class,
];
