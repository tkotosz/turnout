<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Terminal;

/** The terminal a step's questions are asked on: someone there to answer, or not. */
final class TerminalTest extends TestCase
{
    public function testLinesAreDataWrittenWithQuietTooNotWithSilent(): void
    {
        $quiet = new BufferedOutput(OutputInterface::VERBOSITY_QUIET);
        $silent = new BufferedOutput(OutputInterface::VERBOSITY_SILENT);

        new Terminal(self::typed(), new SymfonyStyle(self::typed(), $quiet))->writeln(['<b>a</b>', 'b']);
        new Terminal(self::typed(), new SymfonyStyle(self::typed(), $silent))->writeln('c');

        self::assertSame("<b>a</b>\nb\n", $quiet->fetch(), 'as they are');
        self::assertSame('', $silent->fetch());
    }

    public function testAYesOrNoQuestionIsAskedNoByDefault(): void
    {
        $style = new RecordingStyle([true]);

        self::assertTrue(new Terminal(self::typed(), $style)->confirm('Sure?'));
        self::assertCount(1, $style->asked);
        self::assertFalse($style->asked[0]->getDefault(), 'no, unless the question says otherwise');
    }

    public function testWithoutSomeoneThereNothingIsAskedAndYesIsNotAssumed(): void
    {
        $input = self::typed();
        $input->setInteractive(false);
        $style = new RecordingStyle([true]);

        self::assertNull(new Terminal($input, $style)->confirm('Sure?', default: true));
        self::assertSame([], $style->asked);
    }

    public function testTheCommandsOwnYesAnswersWithoutAsking(): void
    {
        $input = self::typed();
        $input->setInteractive(false);
        $style = new RecordingStyle([false]);

        self::assertTrue(new Terminal($input, $style)->confirm('Sure?', yes: true));
        self::assertTrue(new Terminal(self::typed(), $style)->confirm('Sure?', yes: true), 'with someone there too');
        self::assertSame([], $style->asked);
    }

    public function testWithoutATerminalNothingIsAskedAndTheDefaultIsNotTaken(): void
    {
        self::assertSame(
            ['{"interactive":false,"answer":null}', ''],
            self::ask('confirm', ['file', '/dev/null', 'r'])['output'],
            'stdin at its end (cron, an agent): not "yes", the default',
        );
    }

    public function testAPipeNobodyWritesToDoesNotHang(): void
    {
        self::assertSame(['{"interactive":false,"answer":null}', ''], self::ask('confirm', ['pipe', 'r'])['output']);
    }

    public function testArgumentsNotTypedAreNotAskedForWithoutATerminal(): void
    {
        $cases = ['stdin at its end' => ['file', '/dev/null', 'r'], 'an open pipe' => ['pipe', 'r']];
        foreach ($cases as $case => $stdin) {
            $ran = self::ask('book', $stdin);

            self::assertSame(1, $ran['code'], $case);
            self::assertSame('', $ran['output'][0], $case);
            self::assertStringNotContainsString('Who stays?', $ran['output'][1], "$case: not asked");
            self::assertStringContainsString('Not enough arguments', $ran['output'][1], $case);
        }
    }

    /** An input as tests type answers: a stream of their own (answers typed), interactive. */
    private static function typed(): ArrayInput
    {
        $input = new ArrayInput([]);
        $stream = fopen('php://memory', 'r');
        self::assertIsResource($stream);
        $input->setStream($stream);

        return $input;
    }

    /**
     * Runs the fixture with the standard input given, left open until it ends (or 5 seconds).
     *
     * @param list<string> $stdin a proc_open descriptor
     * @return array{code: int, output: array{string, string}} the exit code; the output and the error output
     */
    private static function ask(string $what, array $stdin): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/Fixtures/ask.php', $what],
            [0 => $stdin, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $until = microtime(true) + 5;
        while (($status = proc_get_status($process))['running'] && microtime(true) < $until) {
            usleep(10_000);
        }
        if ($status['running']) {
            proc_terminate($process, \SIGKILL);
            proc_close($process);
            self::fail('the question waited for an answer nobody can give');
        }
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        return ['code' => $status['exitcode'], 'output' => [$out, $err]];
    }
}
