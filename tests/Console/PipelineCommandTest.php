<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Generator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\Tone;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Tests\Console\Effects\AskOnly;
use Turnout\Tests\Console\Effects\Delete;
use Turnout\Tests\Console\Effects\DeleteInput;

/** A command made of a pipeline: its description, the signals it takes, what it writes. */
final class PipelineCommandTest extends TestCase
{
    public function testItHasTheCommandsDescription(): void
    {
        self::assertSame('Deletes users', self::command(Pipeline::for(DeleteInput::class))->getDescription());
    }

    public function testCtrlCIsTakenOnlyWhenAStepReportsWhereverItIs(): void
    {
        $reports = Pipeline::for(DeleteInput::class)->pipe(Delete::class);
        $heldReports = Pipeline::for(DeleteInput::class)->pipe(Pipeline::for(DeleteInput::class)->pipe(Delete::class));
        $asksOnly = Pipeline::for(DeleteInput::class)->pipe(AskOnly::class);
        $nothing = Pipeline::for(DeleteInput::class)->pipe(static fn (DeleteInput $i): Outcome => Outcome::text('x'));

        self::assertSame([\SIGINT, \SIGTERM], self::command($reports)->getSubscribedSignals());
        self::assertSame(
            [\SIGINT, \SIGTERM],
            self::command($heldReports)->getSubscribedSignals(),
            'in a pipeline it holds',
        );
        self::assertSame([], self::command($asksOnly)->getSubscribedSignals(), 'a question cannot be stopped');
        self::assertSame([], self::command($nothing)->getSubscribedSignals());
    }

    public function testNotesAndWarningsGoToTheErrorOutput(): void
    {
        $tester = new CommandTester(self::command(Pipeline::for(DeleteInput::class)->pipe(
            static fn (DeleteInput $i): Outcome => Outcome::text('done')
                ->with(Tone::Note, 'a note')
                ->with(Tone::Warning, 'a warning'),
        )));

        $tester->execute(['names' => 'ada'], ['capture_stderr_separately' => true]);

        self::assertSame("done\n", $tester->getDisplay());
        self::assertStringContainsString('[NOTE] a note', $tester->getErrorOutput());
        self::assertStringContainsString('[WARNING] a warning', $tester->getErrorOutput());
    }

    public function testABarStillDrawnWhenTheRunEndsIsCleared(): void
    {
        $tester = new CommandTester(self::command(Pipeline::for(DeleteInput::class)->pipe(new class {
            /** @return Generator<int, Progress, mixed, Outcome> */
            #[Effects]
            public function __invoke(DeleteInput $input): Generator
            {
                yield new Progress(1, 3, 'Deleting');

                return Outcome::text('stopped early');
            }
        })));

        $tester->execute(['names' => 'ada'], ['capture_stderr_separately' => true, 'decorated' => true]);

        self::assertStringContainsString("\x1b[1G\x1b[2K", $tester->getErrorOutput(), 'the line cleared');
    }

    /** @param Pipeline<DeleteInput, mixed, DomainError> $pipeline */
    private static function command(Pipeline $pipeline): PipelineCommand
    {
        return new PipelineCommand(
            new Command('users:delete', 'Deletes users'),
            $pipeline,
            InputClass::of(DeleteInput::class),
        );
    }
}
