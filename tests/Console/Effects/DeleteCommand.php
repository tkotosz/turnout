<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/** The command: its pipeline, and how its question is answered on the terminal. */
final readonly class DeleteCommand implements AnswersQuestions
{
    public function answers(Terminal $terminal): array
    {
        return [
            Answer::to(ConfirmDeletion::class, static function (ConfirmDeletion $q) use ($terminal): ?bool {
                $terminal->listing($q->names);

                return $terminal->confirm(sprintf('Delete these %d users?', count($q->names)));
            }),
        ];
    }

    /** @return Pipeline<DeleteInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeleteInput::class, 'Delete users')
            ->pipe(new Delete())
            ->pipeError(static fn (NotConfirmed $e): Outcome => Outcome::invalid(
                ['confirm' => 'not confirmed: answer yes, or pass --yes'],
            ))
            ->pipeError(new SomethingBroke());
    }
}
