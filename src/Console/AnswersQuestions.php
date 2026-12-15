<?php

declare(strict_types=1);

namespace Turnout\Console;

use Turnout\Pipeline\Answer;

/**
 * A command whose steps ask questions (steps marked #[Effects], see the library's "Steps that yield
 * effects"): it says how each is answered on the terminal, given the command's input. A command
 * meant to run without a person too declares a flag in its input class and passes it on (the class
 * marked `@implements AnswersQuestions<DeleteInput>`, so `$input` is typed as its input class):
 *
 *     final readonly class DeleteCommand implements AnswersQuestions
 *     {
 *         public function answers(Terminal $terminal, object $input): array
 *         {
 *             return [
 *                 Answer::to(ConfirmDeletion::class, fn (ConfirmDeletion $q): ?bool =>
 *                     $terminal->confirm('Delete them?', yes: $input->yes)),
 *             ];
 *         }
 *     }
 *
 * Progress needs no answer here: every command draws it as a progress bar.
 *
 * @template TInput of object = object the command's input class
 */
interface AnswersQuestions
{
    /**
     * @param TInput $input the input object the command was run with
     * @return list<Answer<*>> its answers come first; the framework's (progress) after
     */
    public function answers(Terminal $terminal, object $input): array;
}
