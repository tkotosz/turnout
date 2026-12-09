<?php

declare(strict_types=1);

namespace Turnout\Console;

use Tkotosz\NoThrow\NoThrow;

/**
 * What a console command's pipeline gives back: the exit code and the messages to write, in
 * order. A value like any other: a test compares it, a run kept records it. Exit codes follow
 * Symfony's: 0 done, 1 failed, 2 used wrongly (the input not right). A run stopped by Ctrl+C
 * exits with 130 (INTERRUPTED), whatever its outcome says.
 */
final readonly class Outcome
{
    public const int SUCCESS = 0;
    public const int FAILURE = 1;
    public const int INVALID = 2;

    /** Stopped by Ctrl+C (128 + SIGINT, as a shell reports it): set by the command, not an outcome. */
    public const int INTERRUPTED = 130;

    /** @param list<Message> $messages */
    #[NoThrow]
    public function __construct(public int $code, public array $messages = [])
    {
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
        return new self($this->code, [...$this->messages, new Message($tone, array_values($lines))]);
    }
}
