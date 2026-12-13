<?php

declare(strict_types=1);

use Turnout\Console\Commands;
use Turnout\Console\Guard;
use Turnout\Tests\Fixtures\Tool\AllowedKinds;
use Turnout\Tests\Fixtures\Tool\Cli;

// A command-line application of its own (Console::standalone()): its commands and its guard. The
// tests run it in their process, and build it into a phar (tests/Console/PharTest.php).

return [
    Commands::class => Cli::class,
    Guard::class => AllowedKinds::class,
];
