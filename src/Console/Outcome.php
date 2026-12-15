<?php

declare(strict_types=1);

namespace Turnout\Console;

use LogicException;
use Tkotosz\NoThrow\NoThrow;

/**
 * What a console command's pipeline gives back: the exit code, the messages to write, in order,
 * and the data it gives, if any (a `Table`, written as `--format` says). A value like any other: a
 * test compares it, a run kept records it. Exit codes follow Symfony's: 0 done, 1 failed, 2 used
 * wrongly (the input not right); an application gives a failure a code of its own with
 * `exitingWith()` (3 to 125), and a command running another program passes that program's code
 * on with `passingThrough()` (0 to 255). A run stopped by Ctrl+C exits with 130 (INTERRUPTED), one stopped by
 * SIGTERM with 143 (TERMINATED), whatever its outcome says.
 */
final readonly class Outcome
{
    public const int SUCCESS = 0;
    public const int FAILURE = 1;
    public const int INVALID = 2;

    /** Stopped by Ctrl+C (128 + SIGINT, as a shell reports it): set by the command, not an outcome. */
    public const int INTERRUPTED = 130;

    /** The highest exit code an application may give: from 126 on, the codes are the shell's. */
    public const int HIGHEST = 125;

    /** The highest exit code a process can give: what `passingThrough()` takes. */
    public const int HIGHEST_PASSED_THROUGH = 255;

    /** Stopped by SIGTERM (128 + SIGTERM: `docker stop`, systemd): set by the command, not an outcome. */
    public const int TERMINATED = 143;

    /** @param list<Message> $messages */
    #[NoThrow]
    public function __construct(public int $code, public array $messages = [], public ?Table $table = null)
    {
    }

    /** Data, exit code 0: the table drawn, or written as CSV or JSON (`--format`). */
    #[NoThrow]
    public static function table(Table $table): self
    {
        return new self(self::SUCCESS, [], $table);
    }

    /** Plain lines on the output, exit code 0: what the command gives (a list, a value). */
    #[NoThrow]
    public static function text(string ...$lines): self
    {
        return new self(self::SUCCESS, [new Message(Tone::Text, array_values($lines))]);
    }

    /** An `[OK]` block, exit code 0. */
    #[NoThrow]
    public static function success(string ...$lines): self
    {
        return new self(self::SUCCESS, [new Message(Tone::Success, array_values($lines))]);
    }

    /** An `[ERROR]` block on the error output, exit code 1. */
    #[NoThrow]
    public static function failure(string ...$lines): self
    {
        return new self(self::FAILURE, [new Message(Tone::Error, array_values($lines))]);
    }

    /**
     * The input's problems by field (`name: at least 2 characters`) in an `[ERROR]` block on the
     * error output, exit code 2.
     *
     * @param array<array-key, string> $problems
     */
    #[NoThrow]
    public static function invalid(array $problems): self
    {
        $lines = [];
        foreach ($problems as $field => $problem) {
            $lines[] = "$field: $problem";
        }

        return new self(self::INVALID, [new Message(Tone::Error, $lines)]);
    }

    /** The same, with a message written after the others (a list, then a warning). */
    #[NoThrow]
    public function with(Tone $tone, string ...$lines): self
    {
        return new self($this->code, [...$this->messages, new Message($tone, array_values($lines))], $this->table);
    }

    /**
     * The same, with another exit code: a failure's own, so a script or an agent tells it from
     * the others (`Outcome::failure('Not logged in')->exitingWith(3)`). The application names its
     * codes and says what each means.
     *
     * @throws LogicException when the code is not between 0 and 125: 126 and up are the shell's
     *                        (130 is Ctrl+C)
     */
    public function exitingWith(int $code): self
    {
        if ($code < self::SUCCESS || $code > self::HIGHEST) {
            throw new LogicException(
                "An exit code is between 0 and 125 (126 and up are the shell's, 130 is Ctrl+C), not $code",
            );
        }

        return new self($code, $this->messages, $this->table);
    }

    /**
     * The same, with the exit code of a program the command ran, as it is: for a command whose job
     * is to run another one (as `env` and `timeout` do), so a script reads the program's code, the
     * shell's from 126 on included (127 not found, 128 + a signal killed by it).
     *
     * @throws LogicException when the code is not between 0 and 255, the codes a process can give
     */
    public function passingThrough(int $code): self
    {
        if ($code < self::SUCCESS || $code > self::HIGHEST_PASSED_THROUGH) {
            throw new LogicException("A program's exit code is between 0 and 255, not $code");
        }

        return new self($code, $this->messages, $this->table);
    }
}
