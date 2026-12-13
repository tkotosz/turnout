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
        $input->setStream(self::memory(implode(PHP_EOL, $answers) . PHP_EOL));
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
        // the verbosity a run before left in the environment (Symfony keeps it there) is not this one's
        $verbosity = getenv('SHELL_VERBOSITY');
        putenv('SHELL_VERBOSITY');
        unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);
        try {
            $code = $console->run($input, $output);
        } finally {
            putenv($verbosity === false ? 'SHELL_VERBOSITY' : "SHELL_VERBOSITY=$verbosity");
            unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);
        }

        return new CommandLineResult($code, self::written($output), self::written($errors));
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
        $pipes = [];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $folder,
            [...getenv(), ...$environment],
        );
        if (!is_resource($process)) {
            throw new LogicException('Cannot start ' . implode(' ', $command));
        }
        fclose($pipes[0]);
        // both read at once, so a process filling one pipe never waits on the other
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $errors = '';
        while (!feof($pipes[1]) || !feof($pipes[2])) {
            $read = array_values(array_filter([$pipes[1], $pipes[2]], static fn ($pipe): bool => !feof($pipe)));
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, 1) === false) {
                break;
            }
            $output .= (string) stream_get_contents($pipes[1]);
            $errors .= (string) stream_get_contents($pipes[2]);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);

        return new CommandLineResult(proc_close($process), $output, $errors);
    }

    /**
     * A stream in memory, holding the text given.
     *
     * @return resource
     * @throws LogicException when it cannot be opened
     */
    private static function memory(string $text = '')
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new LogicException('Cannot open a memory stream');
        }
        fwrite($stream, $text);
        rewind($stream);

        return $stream;
    }

    private static function written(StreamOutput $output): string
    {
        $stream = $output->getStream();
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
