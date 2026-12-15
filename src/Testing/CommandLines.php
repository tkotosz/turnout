<?php

declare(strict_types=1);

namespace Turnout\Testing;

use LogicException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * Running a command line as a person or an agent types it, for end-to-end tests: the exit code,
 * the standard output and the error output kept apart, so a test checks that `--format json`
 * writes only the data on the output, and the message on the error output.
 *
 *     $ran = CommandLines::run(Console::standalone($kernel, 'Ackroyd', 'test'), ['tunnels:list', '--format', 'json']);
 *     self::assertSame(0, $ran->code);
 *     self::assertSame([], json_decode($ran->output, true));
 *
 * `run()` runs the console in the test's process (fast; services replaced through
 * `Kernel::boot()`); `process()` runs a real process: the application's binary, or its phar.
 */
final class CommandLines
{
    private function __construct()
    {
    }

    /**
     * A command line run on a console in this process, read as the shell gives it to a binary.
     * Nothing is asked unless answers are given: then each question takes the next answer, as if
     * typed.
     *
     * @param list<string> $arguments what is typed after the binary's name: `['users:create', 'ada']`
     * @param list<string> $answers
     * @throws LogicException when no memory stream can be opened
     */
    public static function run(Application $console, array $arguments, array $answers = []): CommandLineResult
    {
        $input = new ArgvInput(['console', ...$arguments]);
        $input->setInteractive($answers !== []);
        $input->setStream(self::memory(...$answers));
        $errors = new StreamOutput(self::memory(), decorated: false);
        $output = new class (self::memory(), $errors) extends StreamOutput implements ConsoleOutputInterface {
            /** @var array<ConsoleSectionOutput> */
            private array $sections = [];

            /** @param resource $stream */
            public function __construct($stream, private OutputInterface $errors)
            {
                parent::__construct($stream, decorated: false);
            }

            public function getErrorOutput(): OutputInterface
            {
                return $this->errors;
            }

            public function setErrorOutput(OutputInterface $error): void
            {
                $this->errors = $error;
            }

            // as Symfony's ConsoleOutput: `-q`, `--silent` and `-v` count on the error output too
            public function setVerbosity(int $level): void
            {
                parent::setVerbosity($level);
                $this->errors->setVerbosity($level);
            }

            public function section(): ConsoleSectionOutput
            {
                return new ConsoleSectionOutput(
                    $this->getStream(),
                    $this->sections,
                    $this->getVerbosity(),
                    $this->isDecorated(),
                    $this->getFormatter(),
                );
            }
        };
        $console->setAutoExit(false);
        $code = $console->run($input, $output);

        return new CommandLineResult($code, self::read($output->getStream()), self::read($errors->getStream()));
    }

    /**
     * A command line run as a process of its own: `['php', 'bin/ackroyd', 'list']`, or a phar.
     * Its standard input is closed: nobody answers.
     *
     * @param non-empty-list<string> $command the program and its arguments, not run through a shell
     * @param string|null $folder where it runs (the test's own when null)
     * @param array<string, string> $environment variables set on top of the test's own
     * @throws LogicException when the process cannot be started
     */
    public static function process(array $command, ?string $folder = null, array $environment = []): CommandLineResult
    {
        // the outputs go to files, so a process writing much on both never waits for a reader
        $output = self::file();
        $errors = self::file();
        $pipes = [];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => $output, 2 => $errors],
            $pipes,
            $folder,
            [...getenv(), ...$environment],
        );
        if (!is_resource($process)) {
            throw new LogicException('Cannot start ' . implode(' ', $command));
        }
        fclose($pipes[0]);
        $code = proc_close($process);

        return new CommandLineResult($code, self::read($output), self::read($errors));
    }

    /**
     * A stream in memory, holding the lines given, each ended.
     *
     * @return resource
     * @throws LogicException when it cannot be opened
     */
    private static function memory(string ...$lines)
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new LogicException('Cannot open a memory stream');
        }
        foreach ($lines as $line) {
            fwrite($stream, $line . PHP_EOL);
        }
        rewind($stream);

        return $stream;
    }

    /**
     * A temporary file, removed when closed.
     *
     * @return resource
     * @throws LogicException when it cannot be made
     */
    private static function file()
    {
        $file = tmpfile();
        if ($file === false) {
            throw new LogicException('Cannot make a temporary file for an output');
        }

        return $file;
    }

    /**
     * Everything written to a stream, from its start.
     *
     * @param resource $stream
     */
    private static function read($stream): string
    {
        rewind($stream);
        $text = stream_get_contents($stream);

        return $text === false ? '' : $text;
    }
}
