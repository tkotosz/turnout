<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Follow;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;

final readonly class Writes implements AnswersQuestions
{
    public function answers(Terminal $terminal, object $input): array
    {
        return [Answer::to(Line::class, static function (Line $line) use ($terminal): null {
            $terminal->writeln($line->text);

            return null;
        })];
    }
}
