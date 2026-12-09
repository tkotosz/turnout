<?php

declare(strict_types=1);

use Turnout\Console\Commands;
use Turnout\Tests\Fixtures\Mistakes\Mistakes;

// A project whose console commands are mistakes: one takes a name Symfony's console has, one
// leaves an error unanswered.

return [
    Commands::class => Mistakes::class,
];
