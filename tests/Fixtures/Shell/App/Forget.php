<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * Someone's visits forgotten, asking first on the terminal.
 *
 * @implements AnswersQuestions<Visitor>
 */
final readonly class Forget implements AnswersQuestions
{
    public function answers(Terminal $terminal, object $input): array
    {
        return [
            Answer::to(
                SureToForget::class,
                static fn (SureToForget $q): ?bool => $terminal->confirm("Forget {$q->name}'s visits?"),
            ),
        ];
    }

    /** @return Pipeline<Visitor, string, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Visitor::class, 'Forget')->pipe(ForgetVisits::class);
    }
}
