<?php

declare(strict_types=1);

// Console commands for Ctrl+C, run as a process by the tests:
// - follow: writes a line every 20 ms until stopped, then says how many;
// - stubborn: reports progress, but cannot stop early;
// - plain: yields no report, so Ctrl+C ends it at once.

namespace Turnout\Tests\Fixtures\Follow;

use Symfony\Component\Console\Application;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Pipeline\Pipeline;

require __DIR__ . '/../../vendor/autoload.php';

$plain = Pipeline::for(NoInput::class)->pipe(static function (NoInput $input): Outcome {
    echo "started\n";
    for (;;) {
        usleep(20_000);
    }
});

$console = new Application();
$console->setAutoExit(true);
$console->addCommand(new PipelineCommand(
    new Command('follow', 'Follow'),
    Pipeline::for(NoInput::class)->pipe(new Follow()),
    InputClass::of(NoInput::class),
    questions: new Writes(),
));
$console->addCommand(new PipelineCommand(
    new Command('stubborn', 'Stubborn'),
    Pipeline::for(NoInput::class)->pipe(new Stubborn()),
    InputClass::of(NoInput::class),
));
$console->addCommand(new PipelineCommand(new Command('plain', 'Plain'), $plain, InputClass::of(NoInput::class)));
$console->run();
