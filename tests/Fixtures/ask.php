<?php

declare(strict_types=1);

// A Terminal asking a yes/no question whose default is yes, as a command run by a person, an
// agent or cron does: run as a process by the tests, with a standard input of their choosing.
// Writes on the standard output whether someone was there to answer, and the answer.

namespace Turnout\Tests\Fixtures;

use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Terminal;

require __DIR__ . '/../../vendor/autoload.php';

$input = new ArgvInput(['ask']);
$terminal = new Terminal($input, new SymfonyStyle($input, new ConsoleOutput()));

echo json_encode([
    'interactive' => $terminal->interactive(),
    'answer' => $terminal->confirm('Go on?', default: true),
], JSON_THROW_ON_ERROR);
