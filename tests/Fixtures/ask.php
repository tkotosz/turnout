<?php

declare(strict_types=1);

// Questions asked as a command run by a person, an agent or cron asks them: run as a process by
// the tests, with a standard input of their choosing.
// - confirm: a Terminal's yes/no question whose default is yes; writes on the standard output
//   whether someone was there to answer, and the answer;
// - book: a command whose arguments, not typed, are asked for (Booking).

namespace Turnout\Tests\Fixtures;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Console\Booking;

require __DIR__ . '/../../vendor/autoload.php';

if (($argv[1] ?? '') === 'confirm') {
    $input = new ArgvInput(['ask']);
    $terminal = new Terminal($input, new SymfonyStyle($input, new ConsoleOutput()));

    echo json_encode([
        'interactive' => $terminal->interactive(),
        'answer' => $terminal->confirm('Go on?', default: true),
    ], JSON_THROW_ON_ERROR);
    exit(0);
}

$console = new Application();
$console->addCommand(new PipelineCommand(
    new Command('book', 'Book a stay'),
    Pipeline::for(Booking::class)->pipe(static fn (Booking $b): Outcome => Outcome::success("Booked $b->guest")),
    InputClass::of(Booking::class),
));
exit($console->run(new ArgvInput(['ask', 'book'])));
