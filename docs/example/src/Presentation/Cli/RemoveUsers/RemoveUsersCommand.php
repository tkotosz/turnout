<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\RemoveUsers;

use Example\Application\RemoveUsers\Data\ConfirmRemoval;
use Example\Application\RemoveUsers\RemoveUsers;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/**
 * users:remove <prefix> [--yes]: the RemoveUsers use case, its question answered on the terminal,
 * or by its --yes.
 *
 * @implements AnswersQuestions<RemoveUsersInput>
 */
#[Command('users:remove', 'Removes the users whose name starts with a prefix')]
final readonly class RemoveUsersCommand implements AnswersQuestions
{
    public function answers(Terminal $terminal, object $input): array
    {
        return [
            Answer::to(
                ConfirmRemoval::class,
                static function (ConfirmRemoval $question) use ($terminal, $input): ?bool {
                    $terminal->listing($question->names);

                    return $terminal->confirm(
                        sprintf('Remove these %d users?', count($question->names)),
                        yes: $input->yes,
                    );
                },
            ),
        ];
    }

    /** @return Pipeline<RemoveUsersInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RemoveUsersInput::class, 'Remove users command')
            ->pipe(ToPrefix::class)
            ->pipe(RemoveUsers::class)
            ->pipe(SayRemoved::class)
            ->pipeError(NeedsYes::class)
            ->pipeError(SomethingBroke::class);
    }
}
