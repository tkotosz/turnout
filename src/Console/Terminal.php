<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The terminal a command runs in, for answering its steps' questions (AnswersQuestions): it shows
 * what a question is about, and asks, on the error output (the standard output keeps the command's
 * data). A question gives null when nobody can answer it: the command run with `-n`,
 * `--no-interaction`, without a terminal (by an agent, by cron, at the end of a pipe), or stopped
 * with Ctrl+C; the step that asked decides what that means.
 */
final readonly class Terminal
{
    public function __construct(
        private InputInterface $input,
        private SymfonyStyle $io,
        private ?Interrupt $interrupt = null,
    ) {
    }

    /**
     * Lines on the standard output, as they are: a command's data, so written with `--quiet` too
     * (only `--silent` leaves them out), as an outcome's data is.
     *
     * @param string|iterable<string> $lines
     */
    public function writeln(string|iterable $lines): void
    {
        $this->io->writeln($lines, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
    }

    /** @param list<string> $items what a question is about, one item a line, on the error output */
    public function listing(array $items): void
    {
        $this->asking()->listing($items);
    }

    /**
     * Whether someone is there to answer: false with `-n`, when the standard input is not a
     * terminal, and once Ctrl+C was pressed.
     */
    public function interactive(): bool
    {
        return $this->input->isInteractive() && self::attached($this->input) && !$this->interrupted();
    }

    /**
     * Yes or no; null when nobody can answer. `$yes` answers yes without asking: the command's own
     * flag for running without a person (`yes: $input->yes`), never after Ctrl+C. Ctrl+C at the
     * prompt is no answer (null), not the default.
     */
    public function confirm(string $question, bool $default = false, bool $yes = false): ?bool
    {
        if ($this->interrupted()) {
            return null;
        }
        if ($yes) {
            return true;
        }
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->asking()->confirm($question, $default);

        return $this->interrupted() ? null : $answer;
    }

    /**
     * One of the choices; null when nobody can answer.
     *
     * @param list<string> $choices
     */
    public function choose(string $question, array $choices, ?string $default = null): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $chosen = $this->asking()->choice($question, $choices, $default);

        return is_string($chosen) && !$this->interrupted() ? $chosen : null;
    }

    /** A line of text; null when nobody can answer. */
    public function ask(string $question, ?string $default = null): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->asking()->ask($question, $default);

        return is_string($answer) && !$this->interrupted() ? $answer : null;
    }

    /** A line of text not shown as it is typed (a password); null when nobody can answer. */
    public function secret(string $question): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->asking()->askHidden($question);

        return is_string($answer) && !$this->interrupted() ? $answer : null;
    }

    /**
     * Whether answers can be typed on this input: it has a stream of its own (the answers a test
     * types), or the standard input is a terminal. Symfony Console makes an input non-interactive
     * only for `-n`, so a command run without a terminal (an agent, cron, a pipe) would otherwise
     * ask, and take the prompt's default, ask again for ever, or wait for ever.
     */
    public static function attached(InputInterface $input): bool
    {
        if ($input instanceof StreamableInputInterface && $input->getStream() !== null) {
            return true;
        }

        return stream_isatty(STDIN);
    }

    /** Where questions are asked: the error output. */
    private function asking(): SymfonyStyle
    {
        return $this->io->getErrorStyle();
    }


    /**
     * Ctrl+C was pressed during the run: whatever a prompt read then is no answer.
     *
     * @phpstan-impure it changes while a prompt waits
     */
    private function interrupted(): bool
    {
        return $this->interrupt?->pressed() ?? false;
    }
}
