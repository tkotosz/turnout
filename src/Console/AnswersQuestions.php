<?php

declare(strict_types=1);

namespace Turnout\Console;

use Turnout\Pipeline\Answer;

/**
 * A command whose steps ask questions (steps marked #[Effects], see the library's "Steps that yield
 * effects"): it says how each is answered on the terminal. The command gets `--yes` (`-y`), which
 * answers every yes/no question with yes.
 *
 *     public function answers(Terminal $terminal): array
 *     {
 *         return [
 *             Answer::to(ConfirmDeletion::class, fn (ConfirmDeletion $q): ?bool => $terminal->confirm('Delete them?')),
 *         ];
 *     }
 *
 * Progress needs no answer here: every command draws it as a progress bar.
 */
interface AnswersQuestions
{
    /** @return list<Answer<*>> its answers come first; the framework's (progress) after */
    public function answers(Terminal $terminal): array;
}
