<?php

declare(strict_types=1);

// Console commands for Ctrl+C, run as a process by the tests:
// - follow: writes a line every 20 ms until stopped, then says how many;
// - stubborn: reports progress, but cannot stop early;
// - plain: yields no report, so Ctrl+C ends it at once.

namespace Turnout\Tests\Fixtures\Follow;

use Symfony\Component\Console\Application;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\Terminal;
use Turnout\Console\Tone;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Pipeline\Report;
use Turnout\Pipeline\Stop;

require __DIR__ . '/../../vendor/autoload.php';

/** A line, written as it comes. */
final readonly class Line implements Report
{
    public function __construct(public string $text)
    {
    }
}

final readonly class Follow
{
    /** @return \Generator<int, Line, mixed, Outcome> */
    #[Effects]
    public function __invoke(NoInput $input): \Generator
    {
        for ($n = 1; ; ++$n) {
            if ((yield from Ask::for(new Line("line $n"))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $n lines");
            }
            usleep(20_000);
        }
    }
}

final readonly class Writes implements AnswersQuestions
{
    public function answers(Terminal $terminal): array
    {
        return [Answer::to(Line::class, static function (Line $line) use ($terminal): null {
            $terminal->writeln($line->text);

            return null;
        })];
    }
}

final readonly class Stubborn
{
    /** @return \Generator<int, Progress, mixed, Outcome> */
    #[Effects]
    public function __invoke(NoInput $input): \Generator
    {
        for ($n = 1; ; ++$n) {
            yield new Progress($n);
            usleep(20_000);
        }
    }
}

$plain = Pipeline::for(NoInput::class)->pipe(static function (NoInput $input): Outcome {
    echo "started\n";
    for (;;) {
        usleep(20_000);
    }
});

$console = new Application();
$console->setAutoExit(true);
$console->addCommand(new PipelineCommand(new Command('follow', 'Follow'), Pipeline::for(NoInput::class)->pipe(new Follow()), InputClass::of(NoInput::class), questions: new Writes()));
$console->addCommand(new PipelineCommand(new Command('stubborn', 'Stubborn'), Pipeline::for(NoInput::class)->pipe(new Stubborn()), InputClass::of(NoInput::class)));
$console->addCommand(new PipelineCommand(new Command('plain', 'Plain'), $plain, InputClass::of(NoInput::class)));
$console->run();
