<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Interrupt;
use Turnout\Console\StopOnInterrupt;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\Progress;
use Turnout\Pipeline\Stop;
use Turnout\Pipeline\Waiting;

/**
 * Ctrl+C on a command, sent to a real process (tests/Fixtures/follow.php): the first asks the run
 * to stop, the second ends it, and a command yielding no report ends at once.
 */
#[RequiresPhpExtension('pcntl')]
final class InterruptTest extends TestCase
{
    public function testTheFirstCtrlCStopsAStepThatCanStopItsOutcomeWrittenExitCode130(): void
    {
        [$code, $out, $err] = self::interrupt('follow', 'line 3', 1);

        self::assertSame(130, $code);
        self::assertMatchesRegularExpression('/^(line \d+\n)+$/', $out, 'only the lines on the output');
        preg_match_all('/^line (\d+)$/m', $out, $lines);
        self::assertStringContainsString('Stopping… (Ctrl+C again to end at once)', $err);
        self::assertStringContainsString(
            '[NOTE] Stopped after ' . count($lines[1]) . ' lines',
            $err,
            'the summary on the error output',
        );
    }

    public function testAStepThatCannotStopEndsOnTheSecondCtrlC(): void
    {
        [$code, , $err] = self::interrupt('stubborn', null, 2);

        self::assertSame(130, $code);
        self::assertStringContainsString('Stopping…', $err);
    }

    public function testSigtermStopsAStepThatCanStopAsCtrlCDoesExitCode143(): void
    {
        [$code, $out, $err] = self::interrupt('follow', 'line 3', 1, \SIGTERM);

        self::assertSame(143, $code);
        self::assertMatchesRegularExpression('/^(line \d+\n)+$/', $out);
        self::assertStringContainsString('Stopping… (asked to stop)', $err);
        self::assertStringContainsString('[NOTE] Stopped after', $err, 'its round ended, the outcome written');
    }

    public function testTheSecondSigtermEndsAStepThatCannotStop(): void
    {
        [$code, , $err] = self::interrupt('stubborn', null, 2, \SIGTERM);

        self::assertSame(143, $code);
        self::assertStringContainsString('Stopping…', $err);
    }

    public function testACommandYieldingNoReportEndsOnTheFirstCtrlC(): void
    {
        [$code, $out, $err] = self::interrupt('plain', 'started', 1);

        self::assertSame(130, $code, 'ended by the signal');
        self::assertSame("started\n", $out);
        self::assertStringNotContainsString('Stopping', $err);
    }

    public function testOnceInterruptedEveryReportIsAnsweredStopAfterTheCommandsOwnAnswer(): void
    {
        $seen = [];
        $interrupt = new Interrupt();
        $answers = new StopOnInterrupt(new AnswersBy(
            Answer::to(Progress::class, static function (Progress $p) use (&$seen): null {
                $seen[] = $p->done;

                return null;
            }),
            Answer::to(Sure::class, static fn (Sure $q): bool => true),
        ), $interrupt);

        self::assertNull($answers->answer(new Progress(1)));
        $interrupt->press();
        self::assertEquals(new Stop(), $answers->answer(new Progress(2)));
        self::assertEquals(new Stop(), $answers->answer(new Waiting()), 'a report nobody answers');
        self::assertTrue($answers->answer(new Sure()), 'a question answered as before');
        self::assertSame([1, 2], $seen);
    }

    public function testAPromptCutByCtrlCIsNoAnswerNotItsDefault(): void
    {
        stream_wrapper_register('ctrlc', CtrlCWhileReading::class);
        try {
            $interrupt = new Interrupt();
            CtrlCWhileReading::$interrupt = $interrupt;
            $stream = fopen('ctrlc://prompt', 'r');
            self::assertIsResource($stream);
            $input = new ArrayInput([]);
            $input->setStream($stream);
            $terminal = new Terminal($input, new SymfonyStyle($input, new BufferedOutput()), false, $interrupt);

            self::assertNull($terminal->confirm('Go on?', default: true), 'an empty read would be the default: yes');
            self::assertNull(
                new Terminal($input, new SymfonyStyle($input, new BufferedOutput()), true, $interrupt)
                    ->confirm('Go on?'),
                'not even with --yes',
            );
            self::assertFalse($terminal->interactive());
        } finally {
            stream_wrapper_unregister('ctrlc');
            CtrlCWhileReading::$interrupt = null;
        }
    }

    /**
     * Runs the fixture's command, waits for its output to show $after (or a moment), sends the
     * signal (SIGINT unless told) $times times.
     *
     * @return array{int, string, string} the exit code, the output, the error output
     */
    private static function interrupt(string $command, ?string $after, int $times, int $signal = \SIGINT): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/Fixtures/follow.php', $command],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $until = microtime(true) + 5;
        while (($after === null ? strlen($err) < 40 : !str_contains($out, $after)) && microtime(true) < $until) {
            usleep(10_000);
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
        }
        for ($i = 0; $i < $times; ++$i) {
            proc_terminate($process, $signal);
            usleep(100_000);
        }
        $until = microtime(true) + 5;
        // the status of an ended process is given once: the call that sees it end keeps it
        while (($status = proc_get_status($process))['running'] && microtime(true) < $until) {
            usleep(10_000);
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
        }
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        proc_close($process);
        if ($status['running']) {
            self::fail("$command still running after Ctrl+C");
        }

        return [$status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'], $out, $err];
    }
}
