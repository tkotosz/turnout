<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The terminal a command runs in, for answering its steps' questions (AnswersQuestions): it shows
 * what a question is about, and asks. A question gives null when nobody can answer it (the command
 * run with `-n`, `--no-interaction`, or stopped with Ctrl+C), and the step that asked decides what
 * that means.
 */
final readonly class Terminal
{
    public function __construct(
        private InputInterface $input,
        private SymfonyStyle $io,
        private bool $yes = false,
        private ?Interrupt $interrupt = null,
    ) {
    }

    /**
     * Lines on the standard output, as they are.
     *
     * @param string|iterable<string> $lines
     */
    public function writeln(string|iterable $lines): void
    {
        $this->io->writeln($lines, OutputInterface::OUTPUT_RAW);
    }

    /** @param list<string> $items a list, one item a line */
    public function listing(array $items): void
    {
        $this->io->listing($items);
    }

    /** Whether someone is there to answer: false with `-n`, and once Ctrl+C was pressed. */
    public function interactive(): bool
    {
        return $this->input->isInteractive() && !$this->interrupted();
    }

    /**
     * Yes or no: true with `--yes`, without asking; null when nobody can answer. Ctrl+C at the
     * prompt is no answer (null), not the default.
     */
    public function confirm(string $question, bool $default = false): ?bool
    {
        if ($this->interrupted()) {
            return null;
        }
        if ($this->yes) {
            return true;
        }
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->io->confirm($question, $default);

        return $this->interrupted() ? null : $answer;
    }

    /**
     * One of the choices; null when nobody can answer (`--yes` does not choose).
     *
     * @param list<string> $choices
     */
    public function choose(string $question, array $choices, ?string $default = null): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $chosen = $this->io->choice($question, $choices, $default);

        return is_string($chosen) && !$this->interrupted() ? $chosen : null;
    }

    /** A line of text; null when nobody can answer. */
    public function ask(string $question, ?string $default = null): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->io->ask($question, $default);

        return is_string($answer) && !$this->interrupted() ? $answer : null;
    }

    /** A line of text not shown as it is typed (a password); null when nobody can answer. */
    public function secret(string $question): ?string
    {
        if (!$this->interactive()) {
            return null;
        }
        $answer = $this->io->askHidden($question);

        return is_string($answer) && !$this->interrupted() ? $answer : null;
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
